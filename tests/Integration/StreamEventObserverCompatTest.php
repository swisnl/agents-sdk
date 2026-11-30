<?php

namespace Swis\Agents\Tests\Integration;

use GuzzleHttp\Psr7\Response;
use Http\Mock\Client as MockClient;
use OpenAI;
use OpenAI\Responses\Responses\CreateStreamedResponse;
use OpenAI\Responses\Responses\Streaming\OutputItem;
use OpenAI\Responses\Responses\Streaming\OutputTextDelta;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Swis\Agents\Agent;
use Swis\Agents\AgentObserver;
use Swis\Agents\Client\Client as NativeClient;
use Swis\Agents\Client\Responses\Events\Event;
use Swis\Agents\Client\Responses\Events\GenericEvent;
use Swis\Agents\Client\Responses\Events\Heartbeat;
use Swis\Agents\Compat\LenientHttpClient;
use Swis\Agents\Interfaces\AgentInterface;
use Swis\Agents\Orchestrator;
use Swis\Agents\Orchestrator\RunContext;
use Swis\Agents\Tests\Concerns\RequiresOpenAIPhp;

/**
 * An observer written against today's onStreamEvent(CreateStreamedResponse), the way
 * web-converse's OutputObserver uses it, must keep working on the native client.
 */
class StreamEventObserverCompatTest extends TestCase
{
    use RequiresOpenAIPhp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireOpenAIPhp('>=0.20');
    }

    private const FIXTURE = __DIR__.'/../Fixtures/LiteLlm/responses-stream-reasoning-text.sse';

    /**
     * @return array<string, array{string}>
     */
    public static function clients(): array
    {
        return [
            'native client' => ['native'],
            'openai-php with LenientHttpClient' => ['openai-php'],
        ];
    }

    private function orchestrator(string $client, string $body): Orchestrator
    {
        $http = new MockClient();
        $http->addResponse(new Response(200, ['Content-Type' => 'text/event-stream'], $body));

        $orchestrator = (new Orchestrator('Compat'))->disableTracing();

        return $orchestrator->withClient($client === 'native'
            ? new NativeClient(baseUri: 'https://litellm.test/v1', apiKey: 'test', httpClient: $http)
            : (new LenientHttpClient($http))->applyTo(OpenAI::factory()->withApiKey('test')->withBaseUri('litellm.test/v1'))->make());
    }

    #[DataProvider('clients')]
    public function testLegacyStreamEventObserverKeepsWorking(string $client): void
    {
        $observer = new LegacyOutputObserver();
        $orchestrator = $this->orchestrator($client, (string) file_get_contents(self::FIXTURE))->withAgentObserver($observer);

        $response = $orchestrator->runStreamed(new Agent('Qwen'), static function () {
        });

        $this->assertSame('Hallo! Waarmee kan ik je helpen?', $response->content());
        $this->assertSame([
            'response.created',
            'response.output_item.added',
            'response.reasoning_summary_part.added',
            'response.reasoning_summary_text.delta',
            'response.reasoning_summary_text.delta',
            'response.reasoning_summary_text.done',
            'response.reasoning_summary_part.done',
            'response.reasoning_text.delta',
            'response.output_item.done',
            'response.output_item.added',
            'response.content_part.added',
            'response.output_text.delta',
            'response.output_text.delta',
            'response.output_text.delta',
            'response.output_text.done',
            'response.content_part.done',
            'response.output_item.done',
            'response.completed',
        ], $observer->events);
        $this->assertSame('resp_litellm_1', $observer->responseId);
        $this->assertSame([
            ['reasoning', 'rs_9e132eb4', 'in_progress'],
            ['message', 'msg_9e132eb5', 'in_progress'],
        ], $observer->itemsAdded);
        $this->assertSame([
            ['reasoning', 'rs_9e132eb4', 'completed'],
            ['message', 'msg_9e132eb5', 'completed'],
        ], $observer->itemsDone);
        $this->assertSame([
            ['msg_9e132eb5', 'Hallo! '],
            ['msg_9e132eb5', 'Waarmee kan ik '],
            ['msg_9e132eb5', 'je helpen?'],
        ], $observer->deltas);
        $this->assertSame(3, $observer->keepalives);
    }

    public function testUnparsableEventsAreSkippedForLegacyObserversOnly(): void
    {
        $body = implode("\n\n", [
            ': keepalive',
            'data: {"type":"response.created","response":{"id":"resp_1","model":"glm","output":[]}}',
            'data: {"type":"response.vendor_progress","percent":40}',
            'data: {"type":"response.output_item.added","output_index":0,"item":{"type":"message"}}',
            'data: {"type":"response.output_text.delta","item_id":"msg_1","delta":"Hoi"}',
            'data: {"type":"response.completed","response":{"id":"resp_1","model":"glm","output":[]}}',
            'data: [DONE]',
        ])."\n\n";

        $legacy = new LegacyOutputObserver();
        $current = new class () extends AgentObserver {
            /** @var list<Event> */
            public array $events = [];

            public function onResponseEvent(AgentInterface $agent, Event $event, RunContext $context): void
            {
                $this->events[] = $event;
            }
        };

        $response = $this->orchestrator('native', $body)
            ->withAgentObserver($legacy)
            ->withAgentObserver($current)
            ->runStreamed(new Agent('GLM'), static function () {
            });

        $this->assertSame('Hoi', $response->content());
        $this->assertSame(['response.created', 'response.output_text.delta', 'response.completed'], $legacy->events);

        $this->assertCount(6, $current->events);
        $this->assertInstanceOf(Heartbeat::class, $current->events[0]);
        $this->assertInstanceOf(GenericEvent::class, $current->events[2]);
        $this->assertSame('response.vendor_progress', $current->events[2]->type);
        $this->assertSame('response.output_item.added', $current->events[3]->type);
    }
}

class LegacyOutputObserver extends AgentObserver
{
    /** @var list<string> */
    public array $events = [];

    public ?string $responseId = null;

    /** @var list<array{string, ?string, ?string}> */
    public array $itemsAdded = [];

    /** @var list<array{string, ?string, ?string}> */
    public array $itemsDone = [];

    /** @var list<array{string, string}> */
    public array $deltas = [];

    public int $keepalives = 0;

    public function onStreamEvent(AgentInterface $agent, string $event, CreateStreamedResponse $response, RunContext $context): void
    {
        $this->events[] = $event;

        match ($event) {
            'response.created' => $this->responseId = $response->response->response->id,
            'response.output_item.added' => $this->itemsAdded[] = $this->describe($response->response),
            'response.output_item.done' => $this->itemsDone[] = $this->describe($response->response),
            'response.output_text.delta' => $this->onOutputTextDelta($response->response),
            'response.reasoning_summary_text.delta',
            'response.reasoning_text.delta' => $this->keepalives++,
            default => null,
        };
    }

    /**
     * @return array{string, ?string, ?string}
     */
    private function describe(mixed $response): array
    {
        assert($response instanceof OutputItem);

        return [$response->item->type, $response->item->id, $response->item->status ?? null];
    }

    private function onOutputTextDelta(mixed $response): void
    {
        assert($response instanceof OutputTextDelta);

        $this->deltas[] = [$response->itemId, $response->delta];
    }
}
