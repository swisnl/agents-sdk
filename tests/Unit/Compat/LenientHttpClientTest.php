<?php

namespace Swis\Agents\Tests\Unit\Compat;

use GuzzleHttp\Psr7\Response;
use GuzzleHttp\Psr7\Utils;
use Http\Mock\Client as MockClient;
use OpenAI;
use OpenAI\Client;
use OpenAI\Responses\Responses\Output\OutputMessage;
use OpenAI\Responses\Responses\Streaming\OutputTextDelta;
use OpenAI\Responses\Responses\Streaming\ReasoningSummaryPart;
use OpenAI\Responses\Responses\Streaming\Response as StreamingResponse;
use OpenAI\Responses\Responses\Tool\FunctionTool;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\StreamInterface;
use Swis\Agents\Compat\LenientHttpClient;
use Swis\Agents\Compat\NormalizingEventStream;
use Swis\Agents\Tests\Concerns\RequiresOpenAIPhp;

class LenientHttpClientTest extends TestCase
{
    use RequiresOpenAIPhp;

    private const FIXTURES = __DIR__.'/../../Fixtures/LiteLlm/';

    private MockClient $http;

    private Client $client;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireOpenAIPhp('>=0.20');

        $this->http = new MockClient();
        $this->client = (new LenientHttpClient($this->http))
            ->applyTo(OpenAI::factory()->withApiKey('test')->withBaseUri('litellm.test/v1'))
            ->make();
    }

    public function testStreamedLiteLlmResponseParses(): void
    {
        $this->http->addResponse(new Response(200, ['Content-Type' => 'text/event-stream'], (string) file_get_contents(self::FIXTURES.'responses-stream.sse')));

        $events = [];
        $text = '';
        foreach ($this->client->responses()->createStreamed(['model' => 'qwen', 'input' => 'Hoi']) as $event) {
            $events[] = $event->event;
            if ($event->response instanceof OutputTextDelta) {
                $text .= $event->response->delta;
            }
            if ($event->event === 'response.completed') {
                $this->assertInstanceOf(StreamingResponse::class, $event->response);
                $completed = $event->response->response;
            }
            if ($event->response instanceof ReasoningSummaryPart && $event->event === 'response.reasoning_summary_part.done') {
                $this->assertSame('Even nadenken.', $event->response->part->text);
            }
        }

        $this->assertSame('Hallo! Waarmee kan ik je helpen?', $text);
        $this->assertCount(17, $events);
        $this->assertContains('response.reasoning_summary_part.added', $events);
        $this->assertNotContains('response.reasoning_part.added', $events);
        $this->assertTrue(isset($completed));
        $this->assertSame('Hallo! Waarmee kan ik je helpen?', $completed->outputText);
        $this->assertSame(0, $completed->usage?->inputTokensDetails->cachedTokens);
        $this->assertInstanceOf(FunctionTool::class, $completed->tools[0]);
    }

    public function testCreatedLiteLlmResponseParses(): void
    {
        $this->http->addResponse(new Response(200, ['Content-Type' => 'application/json'], (string) file_get_contents(self::FIXTURES.'responses-create.json')));

        $response = $this->client->responses()->create(['model' => 'qwen', 'input' => 'Hoi']);

        $this->assertSame('auto', $response->toolChoice);
        $this->assertTrue($response->parallelToolCalls);
        $this->assertNull($response->text);
        $this->assertInstanceOf(OutputMessage::class, $response->output[1]);
        $this->assertSame('Hallo! Waarmee kan ik je helpen?', $response->outputText);
        $this->assertSame(0, $response->usage?->outputTokensDetails->reasoningTokens);
    }

    public function testNonResponsesEndpointsPassThroughUntouched(): void
    {
        $body = '{"object":"list","data":[{"id":"qwen","object":"model","created":0,"owned_by":"litellm"}]}';
        $this->http->addResponse(new Response(200, ['Content-Type' => 'application/json'], $body));

        $models = $this->client->models()->list();

        $this->assertSame('qwen', $models->data[0]->id);
    }

    public function testEventStreamRewritesSplitChunksAndKeepsComments(): void
    {
        $raw = ": keepalive\r\n\r\nevent: response.reasoning_part.added\r\ndata: {\"type\":\"response.reasoning_part.added\",\"item_id\":\"rs\",\"output_index\":0,\"part\":{\"type\":\"reasoning_text\",\"text\":\"ü\"}}\r\n\r\ndata: [DONE]";
        $stream = new NormalizingEventStream($this->chunked($raw, 7));

        $out = '';
        while (! $stream->eof()) {
            $out .= $stream->read(3);
        }

        $this->assertStringStartsWith(": keepalive\r\n\r\nevent: response.reasoning_summary_part.added\r\n", $out);
        $this->assertStringContainsString('"type":"response.reasoning_summary_part.added"', $out);
        $this->assertStringContainsString('"summary_index":0', $out);
        $this->assertStringContainsString('"text":"ü"', $out);
        $this->assertStringEndsWith("\r\n\r\ndata: [DONE]", $out);
    }

    private function chunked(string $raw, int $size): StreamInterface
    {
        $chunks = str_split($raw, $size);

        return Utils::streamFor((function () use ($chunks) {
            foreach ($chunks as $chunk) {
                yield $chunk;
            }
        })());
    }
}
