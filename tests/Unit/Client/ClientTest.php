<?php

namespace Swis\Agents\Tests\Unit\Client;

use GuzzleHttp\Client as GuzzleClient;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response as HttpResponse;
use Http\Mock\Client as MockClient;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;
use Swis\Agents\Client\Client;
use Swis\Agents\Client\Exceptions\ApiException;
use Swis\Agents\Client\Responses\Events\ContentPartEvent;
use Swis\Agents\Client\Responses\Events\ErrorEvent;
use Swis\Agents\Client\Responses\Events\Event;
use Swis\Agents\Client\Responses\Events\FunctionCallArgumentsDone;
use Swis\Agents\Client\Responses\Events\GenericEvent;
use Swis\Agents\Client\Responses\Events\Heartbeat;
use Swis\Agents\Client\Responses\Events\OutputItemEvent;
use Swis\Agents\Client\Responses\Events\ReasoningDelta;
use Swis\Agents\Client\Responses\Events\ReasoningDone;
use Swis\Agents\Client\Responses\Events\ReasoningPartEvent;
use Swis\Agents\Client\Responses\Events\ResponseEvent;
use Swis\Agents\Client\Responses\Events\TextDelta;
use Swis\Agents\Client\Responses\Output\GenericOutputItem;
use Swis\Agents\Client\Responses\Output\OutputFunctionCall;
use Swis\Agents\Client\Responses\Output\OutputMessage;
use Swis\Agents\Client\Responses\Output\OutputReasoning;
use Swis\Agents\Tests\Fixtures\ScriptedStream;

class ClientTest extends TestCase
{
    private const FIXTURES = __DIR__.'/../../Fixtures/LiteLlm/';

    private MockClient $http;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();

        $this->http = new MockClient();
        $this->client = new Client(
            baseUri: 'litellm.test/v1/',
            apiKey: 'sk-test',
            headers: ['X-Tenant' => 'demo'],
            query: ['api-version' => '2025-04-01-preview'],
            httpClient: $this->http,
        );
    }

    private function sse(string $body): HttpResponse
    {
        return new HttpResponse(200, ['Content-Type' => 'text/event-stream'], $body);
    }

    /**
     * @return list<Event>
     */
    private function stream(HttpResponse $response): array
    {
        $this->http->addResponse($response);

        return iterator_to_array($this->client->responses()->createStreamed(['model' => 'qwen', 'input' => 'Hoi']), false);
    }

    public function testStreamsTheRawLiteLlmFixtureWithoutNormalization(): void
    {
        $events = $this->stream($this->sse((string) file_get_contents(self::FIXTURES.'responses-stream.sse')));

        $request = $this->http->getLastRequest();
        $this->assertSame('https://litellm.test/v1/responses?api-version=2025-04-01-preview', (string) $request->getUri());
        $this->assertSame('Bearer sk-test', $request->getHeaderLine('Authorization'));
        $this->assertSame('demo', $request->getHeaderLine('X-Tenant'));
        $this->assertSame('text/event-stream', $request->getHeaderLine('Accept'));
        $this->assertSame(['model' => 'qwen', 'input' => 'Hoi', 'stream' => true], json_decode((string) $request->getBody(), true));

        $this->assertCount(18, $events);
        $this->assertInstanceOf(Heartbeat::class, $events[8]);
        $this->assertSame(Heartbeat::COMMENT, $events[8]->reason);
        $this->assertSame('keepalive', $events[8]->comment);

        $text = implode('', array_map(fn (TextDelta $e) => $e->delta, array_values(array_filter($events, fn ($e) => $e instanceof TextDelta))));
        $this->assertSame('Hallo! Waarmee kan ik je helpen?', $text);

        $reasoning = array_values(array_filter($events, fn ($e) => $e instanceof ReasoningDelta));
        $this->assertSame(ReasoningDelta::SUMMARY, $reasoning[0]->kind);
        $this->assertSame(0, $reasoning[0]->index);
        $this->assertSame(0, $reasoning[0]->sequenceNumber);

        $parts = array_values(array_filter($events, fn ($e) => $e instanceof ReasoningPartEvent));
        $this->assertSame('response.reasoning_summary_part.done', $parts[1]->type);
        $this->assertSame('Even nadenken.', $parts[1]->part->text);
        $this->assertSame(5, $parts[1]->sequenceNumber);

        $contentPart = array_values(array_filter($events, fn ($e) => $e instanceof ContentPartEvent))[0];
        $this->assertSame('reasoning_text', $contentPart->part->type);

        $reasoningItem = $events[1];
        $this->assertInstanceOf(OutputItemEvent::class, $reasoningItem);
        $this->assertInstanceOf(OutputReasoning::class, $reasoningItem->item);
        $this->assertSame([], $reasoningItem->item->summary);

        $completed = $events[array_key_last($events)];
        $this->assertInstanceOf(ResponseEvent::class, $completed);
        $this->assertSame('response.completed', $completed->type);
        $this->assertSame('resp_litellm_1', $completed->response->id);
        $this->assertSame('Hallo! Waarmee kan ik je helpen?', $completed->response->outputText());
        $this->assertSame(59, $completed->response->usage?->totalTokens);
        $this->assertSame(0, $completed->response->usage?->cachedTokens);
    }

    public function testCreateParsesTheRawLiteLlmFixture(): void
    {
        $this->http->addResponse(new HttpResponse(200, ['Content-Type' => 'application/json'], (string) file_get_contents(self::FIXTURES.'responses-create.json')));

        $response = $this->client->responses()->create(['model' => 'qwen', 'input' => 'Hoi', 'stream' => true]);

        $this->assertArrayNotHasKey('stream', json_decode((string) $this->http->getLastRequest()->getBody(), true));
        $this->assertSame('completed', $response->status);
        $this->assertInstanceOf(OutputReasoning::class, $response->output[0]);
        $this->assertInstanceOf(OutputMessage::class, $response->output[1]);
        $this->assertSame('Hallo! Waarmee kan ik je helpen?', $response->outputText());
        $this->assertSame(42, $response->usage?->inputTokens);
    }

    public function testUnknownAndKeepaliveEventsDoNotThrow(): void
    {
        $events = $this->stream($this->sse(implode("\n\n", [
            'data: {"type":"response.something_new","foo":"bar"}',
            'data: {"type":"keepalive"}',
            'event: vendor.custom'."\n".'data: {"no_type":true}',
            'data: not json',
            'data: {"type":"response.output_item.done","item":{"type":"web_search_call","id":"ws_1"}}',
            'data: [DONE]',
            'data: {"type":"response.output_text.delta","delta":"after done"}',
        ])."\n\n"));

        $this->assertCount(5, $events);
        $this->assertInstanceOf(GenericEvent::class, $events[0]);
        $this->assertSame('bar', $events[0]->raw['foo']);
        $this->assertInstanceOf(Heartbeat::class, $events[1]);
        $this->assertSame(Heartbeat::KEEPALIVE, $events[1]->reason);
        $this->assertSame('vendor.custom', $events[2]->type);
        $this->assertSame('unparsable', $events[3]->type);
        $this->assertInstanceOf(OutputItemEvent::class, $events[4]);
        $this->assertInstanceOf(GenericOutputItem::class, $events[4]->item);
    }

    public function testWronglyTypedFieldsFallBackToDefaults(): void
    {
        $events = $this->stream($this->sse(implode("\n\n", [
            'data: {"type":"response.output_text.delta","delta":null,"item_id":12,"output_index":"3","sequence_number":"x"}',
            'data: {"type":"response.output_item.done","item":{"type":"function_call","name":"lookup","arguments":{"q":"wet"},"id":"fc_1"}}',
            'data: {"type":"response.function_call_arguments.done","arguments":"{}"}',
            'data: {"type":"response.reasoning_text.done","text":"denk","content_index":1}',
            'data: {"type":"response.completed","response":{"output":"nope","usage":{"prompt_tokens":3,"completion_tokens":4}}}',
            'data: {"type":"error","message":"rate limited","code":"429"}',
        ])."\n\n"));

        $this->assertInstanceOf(TextDelta::class, $events[0]);
        $this->assertSame('', $events[0]->delta);
        $this->assertSame('12', $events[0]->itemId);
        $this->assertSame(3, $events[0]->outputIndex);
        $this->assertSame(0, $events[0]->sequenceNumber);

        $this->assertInstanceOf(OutputItemEvent::class, $events[1]);
        $this->assertInstanceOf(OutputFunctionCall::class, $events[1]->item);
        $this->assertSame('fc_1', $events[1]->item->callId);
        $this->assertSame('{"q":"wet"}', $events[1]->item->arguments);

        $this->assertInstanceOf(FunctionCallArgumentsDone::class, $events[2]);
        $this->assertInstanceOf(ReasoningDone::class, $events[3]);
        $this->assertSame(ReasoningDelta::TEXT, $events[3]->kind);
        $this->assertSame(1, $events[3]->index);

        $this->assertInstanceOf(ResponseEvent::class, $events[4]);
        $this->assertSame([], $events[4]->response->output);
        $this->assertSame(7, $events[4]->response->usage?->totalTokens);

        $this->assertInstanceOf(ErrorEvent::class, $events[5]);
        $this->assertSame('rate limited', $events[5]->message);
        $this->assertSame('429', $events[5]->code);
    }

    public function testIdleGapsBecomeHeartbeats(): void
    {
        $client = new Client(
            baseUri: 'https://litellm.test/v1',
            httpClient: $this->http,
            streamHandler: fn ($request) => $this->sse('')->withBody(new ScriptedStream([
                "data: {\"type\":\"response.output_text.delta\",\"delta\":\"a\"}\n\n",
                '', '', '',
                "data: {\"type\":\"response.output_text.delta\",\"delta\":\"b\"}\n\n",
            ], static function () {
                usleep(5_000);
            })),
            idleHeartbeatSeconds: 0.0,
        );

        $events = iterator_to_array($client->responses()->createStreamed([]), false);

        $this->assertInstanceOf(TextDelta::class, $events[0]);
        $this->assertInstanceOf(TextDelta::class, $events[array_key_last($events)]);
        $heartbeats = array_filter($events, fn ($e) => $e instanceof Heartbeat && $e->reason === Heartbeat::IDLE);
        $this->assertGreaterThanOrEqual(1, count($heartbeats));
    }

    public function testErrorStatusThrowsApiException(): void
    {
        $this->http->addResponse(new HttpResponse(429, ['Content-Type' => 'application/json'], '{"error":{"message":"Too many requests","type":"rate_limit","code":"rate_limit_exceeded"}}'));

        try {
            $this->client->responses()->createStreamed([]);
            $this->fail('Expected an ApiException');
        } catch (ApiException $exception) {
            $this->assertSame(429, $exception->statusCode);
            $this->assertSame('rate_limit', $exception->errorType);
            $this->assertSame('rate_limit_exceeded', $exception->errorCode);
            $this->assertStringContainsString('Too many requests', $exception->getMessage());
        }
    }

    public function testNonJsonErrorBodyIsKept(): void
    {
        $this->http->addResponse(new HttpResponse(502, [], '<html>Bad gateway</html>'));

        $this->expectException(ApiException::class);
        $this->expectExceptionMessage('HTTP 502: <html>Bad gateway</html>');

        $this->client->responses()->create([]);
    }

    public function testInvalidJsonOnSuccessThrowsApiException(): void
    {
        $this->http->addResponse(new HttpResponse(200, [], 'oops'));

        $this->expectException(ApiException::class);

        $this->client->responses()->create([]);
    }

    public function testSendsThroughTheCallersGuzzleStackWithItsOwnOptions(): void
    {
        $seen = [];
        $mock = new MockHandler([
            function (RequestInterface $request, array $options) use (&$seen) {
                $seen[] = [$request, $options];

                return $this->sse("data: {\"type\":\"response.output_text.delta\",\"delta\":\"a\"}\n\n");
            },
            function (RequestInterface $request, array $options) use (&$seen) {
                $seen[] = [$request, $options];

                return new HttpResponse(200, [], (string) file_get_contents(self::FIXTURES.'responses-create.json'));
            },
        ]);
        $stack = HandlerStack::create($mock);
        $stack->push(Middleware::mapRequest(static fn (RequestInterface $r) => $r->withHeader('x-litellm-tags', 'vragenai')));

        $client = (new Client(
            baseUri: 'https://litellm.test/v1',
            apiKey: 'sk-tenant',
            httpClient: new GuzzleClient(['handler' => $stack, 'read_timeout' => 5.0, 'connect_timeout' => 3.0]),
        ))->withHeaders(['x-litellm-session-id' => 'vragenai-thread']);

        iterator_to_array($client->responses()->createStreamed([], ['x-litellm-trace-id' => 'vragenai-trace']));
        $client->responses()->create([]);

        [$streamRequest, $streamOptions] = $seen[0];
        $this->assertTrue($streamOptions['stream']);
        $this->assertSame(5.0, $streamOptions['read_timeout']);
        $this->assertSame(3.0, $streamOptions['connect_timeout']);
        $this->assertSame('vragenai', $streamRequest->getHeaderLine('x-litellm-tags'));
        $this->assertSame('vragenai-thread', $streamRequest->getHeaderLine('x-litellm-session-id'));
        $this->assertSame('vragenai-trace', $streamRequest->getHeaderLine('x-litellm-trace-id'));
        $this->assertSame('Bearer sk-tenant', $streamRequest->getHeaderLine('Authorization'));

        [$createRequest, $createOptions] = $seen[1];
        $this->assertArrayNotHasKey('stream', $createOptions);
        $this->assertSame('vragenai-thread', $createRequest->getHeaderLine('x-litellm-session-id'));
        $this->assertFalse($createRequest->hasHeader('x-litellm-trace-id'));
    }

    public function testStallTimeoutIsPassedToTheStream(): void
    {
        $client = new Client(
            baseUri: 'https://litellm.test/v1',
            httpClient: $this->http,
            streamHandler: fn ($request) => $this->sse('')->withBody(new ScriptedStream(["data: {\"type\":\"response.created\"}\n\n", null, null, null, "data: late\n\n"], static function () {
                usleep(20_000);
            })),
            stallTimeoutSeconds: 0.03,
        );

        $this->expectException(\Swis\Agents\Client\Exceptions\StreamStalledException::class);

        iterator_to_array($client->responses()->createStreamed([]));
    }
}
