<?php

namespace Swis\Agents\Tests\Unit\Compat;

use OpenAI\Responses\Meta\MetaInformation;
use OpenAI\Responses\Responses\CreateResponse;
use OpenAI\Responses\Responses\CreateStreamedResponse;
use OpenAI\Responses\Responses\Output\OutputMessage;
use OpenAI\Responses\Responses\Output\OutputMessageContentOutputText;
use OpenAI\Responses\Responses\Output\OutputReasoning;
use OpenAI\Responses\Responses\Streaming\ContentPart;
use OpenAI\Responses\Responses\Streaming\OutputItem;
use OpenAI\Responses\Responses\Streaming\OutputTextDelta;
use OpenAI\Responses\Responses\Streaming\OutputTextDone;
use OpenAI\Responses\Responses\Streaming\ReasoningSummaryPart;
use OpenAI\Responses\Responses\Streaming\ReasoningSummaryTextDelta;
use OpenAI\Responses\Responses\Streaming\ReasoningSummaryTextDone;
use OpenAI\Responses\Responses\Streaming\ReasoningTextDelta;
use OpenAI\Responses\Responses\Streaming\Response as StreamingResponse;
use OpenAI\Responses\Responses\Tool\FunctionTool;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Swis\Agents\Compat\ResponsesPayloadNormalizer;
use Swis\Agents\Tests\Concerns\RequiresOpenAIPhp;

class ResponsesPayloadNormalizerTest extends TestCase
{
    use RequiresOpenAIPhp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireOpenAIPhp('>=0.20');
    }

    private const MODEL = 'Qwen3.6 35B [NL][agent]';

    /**
     * @return array<string, mixed>
     */
    private static function minimalResponse(array $overrides = []): array
    {
        return array_merge([
            'id' => 'resp_1',
            'object' => 'response',
            'created_at' => 1700000000,
            'status' => 'completed',
            'model' => self::MODEL,
            'output' => [],
        ], $overrides);
    }

    private function parse(array $event): CreateStreamedResponse
    {
        $event = ResponsesPayloadNormalizer::streamEvent($event);
        $event['__meta'] = MetaInformation::from([]);

        return CreateStreamedResponse::from($event);
    }

    /**
     * @return array<string, array{string}>
     */
    public static function reasoningPartEvents(): array
    {
        return [
            'added' => ['added'],
            'done' => ['done'],
        ];
    }

    #[DataProvider('reasoningPartEvents')]
    public function testReasoningPartEventsMapToReasoningSummaryParts(string $phase): void
    {
        $parsed = $this->parse([
            'type' => 'response.reasoning_part.'.$phase,
            'content_index' => 0,
            'item_id' => '9e132eb4e77fd663',
            'output_index' => 0,
            'part' => ['text' => 'Even nadenken.', 'type' => 'reasoning_text'],
            'sequence_number' => 3,
            'model' => self::MODEL,
        ]);

        $this->assertSame('response.reasoning_summary_part.'.$phase, $parsed->event);
        $this->assertInstanceOf(ReasoningSummaryPart::class, $parsed->response);
        $this->assertSame('Even nadenken.', $parsed->response->part->text);
        $this->assertSame(0, $parsed->response->summaryIndex);
    }

    public function testReasoningSummaryTextEventsWithoutSummaryIndex(): void
    {
        $delta = $this->parse([
            'type' => 'response.reasoning_summary_text.delta',
            'item_id' => 'rs_1',
            'output_index' => 0,
            'delta' => 'Even',
        ]);
        $done = $this->parse([
            'type' => 'response.reasoning_summary_text.done',
            'item_id' => 'rs_1',
            'output_index' => 0,
            'text' => 'Even nadenken.',
        ]);

        $this->assertInstanceOf(ReasoningSummaryTextDelta::class, $delta->response);
        $this->assertSame(0, $delta->response->summaryIndex);
        $this->assertInstanceOf(ReasoningSummaryTextDone::class, $done->response);
        $this->assertSame('Even nadenken.', $done->response->text);
    }

    /**
     * @return array<string, array{array<string, mixed>, class-string}>
     */
    public static function eventsWithoutSequenceNumber(): array
    {
        return [
            'response lifecycle' => [['type' => 'response.created', 'response' => self::minimalResponse(['status' => 'in_progress'])], StreamingResponse::class],
            'output item' => [['type' => 'response.output_item.added', 'output_index' => 0, 'item' => ['id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'status' => 'in_progress', 'content' => []]], OutputItem::class],
            'content part' => [['type' => 'response.content_part.added', 'content_index' => 0, 'item_id' => 'msg_1', 'output_index' => 0, 'part' => ['type' => 'output_text', 'text' => '', 'annotations' => []]], ContentPart::class],
            'output text delta' => [['type' => 'response.output_text.delta', 'content_index' => 0, 'item_id' => 'msg_1', 'output_index' => 0, 'delta' => 'Hallo'], OutputTextDelta::class],
            'output text done' => [['type' => 'response.output_text.done', 'content_index' => 0, 'item_id' => 'msg_1', 'output_index' => 0, 'text' => 'Hallo'], OutputTextDone::class],
        ];
    }

    /**
     * @param class-string $expectedClass
     */
    #[DataProvider('eventsWithoutSequenceNumber')]
    public function testEventsWithoutSequenceNumberParse(array $event, string $expectedClass): void
    {
        $parsed = $this->parse($event);

        $this->assertInstanceOf($expectedClass, $parsed->response);
        $this->assertSame(0, $parsed->response->sequenceNumber);
    }

    public function testSequenceNumberIsKeptWhenPresent(): void
    {
        $parsed = $this->parse([
            'type' => 'response.output_text.delta',
            'content_index' => 0,
            'item_id' => 'msg_1',
            'output_index' => 0,
            'delta' => 'Hallo',
            'sequence_number' => 12,
        ]);

        $this->assertInstanceOf(OutputTextDelta::class, $parsed->response);
        $this->assertSame(12, $parsed->response->sequenceNumber);
    }

    /**
     * @return array<string, array{array<string, mixed>, string}>
     */
    public static function unknownContentParts(): array
    {
        return [
            'reasoning text' => [['type' => 'reasoning_text', 'text' => 'Denken'], 'Denken'],
            'reasoning key' => [['type' => 'reasoning', 'reasoning' => 'Denken'], 'Denken'],
            'empty' => [['type' => 'something_new'], ''],
        ];
    }

    #[DataProvider('unknownContentParts')]
    public function testUnknownContentPartTypesBecomeOutputText(array $part, string $expectedText): void
    {
        $parsed = $this->parse([
            'type' => 'response.content_part.added',
            'content_index' => 0,
            'item_id' => 'msg_1',
            'output_index' => 0,
            'part' => $part,
        ]);

        $this->assertInstanceOf(ContentPart::class, $parsed->response);
        $this->assertInstanceOf(OutputMessageContentOutputText::class, $parsed->response->part);
        $this->assertSame($expectedText, $parsed->response->part->text);
    }

    public function testOutputReasoningWithoutSummary(): void
    {
        $parsed = $this->parse([
            'type' => 'response.output_item.done',
            'output_index' => 0,
            'item' => ['id' => 'rs_1', 'type' => 'reasoning', 'status' => 'completed'],
        ]);

        $this->assertInstanceOf(OutputItem::class, $parsed->response);
        $this->assertInstanceOf(OutputReasoning::class, $parsed->response->item);
        $this->assertSame([], $parsed->response->item->summary);
    }

    public function testMessageOutputTextWithoutAnnotations(): void
    {
        $parsed = $this->parse([
            'type' => 'response.output_item.done',
            'output_index' => 0,
            'item' => ['id' => 'msg_1', 'type' => 'message', 'role' => 'assistant', 'status' => 'completed', 'content' => [['type' => 'output_text', 'text' => 'Hallo']]],
        ]);

        $this->assertInstanceOf(OutputMessage::class, $parsed->response->item);
        $this->assertSame('Hallo', $parsed->response->item->content[0]->text);
    }

    public function testCompletedResponseWithoutToolFields(): void
    {
        $parsed = $this->parse([
            'type' => 'response.completed',
            'response' => self::minimalResponse(),
        ]);

        $this->assertInstanceOf(StreamingResponse::class, $parsed->response);
        $this->assertSame('auto', $parsed->response->response->toolChoice);
        $this->assertSame([], $parsed->response->response->tools);
        $this->assertTrue($parsed->response->response->parallelToolCalls);
    }

    public function testFunctionToolWithoutStrictAndParameters(): void
    {
        $response = CreateResponse::from(ResponsesPayloadNormalizer::response(self::minimalResponse([
            'tools' => [['type' => 'function', 'name' => 'lookup', 'description' => 'Look something up']],
        ])), MetaInformation::from([]));

        $this->assertInstanceOf(FunctionTool::class, $response->tools[0]);
        $this->assertFalse($response->tools[0]->strict);
        $this->assertSame([], $response->tools[0]->parameters);
    }

    public function testTextWithoutFormatIsDropped(): void
    {
        $response = CreateResponse::from(ResponsesPayloadNormalizer::response(self::minimalResponse([
            'text' => ['verbosity' => 'medium'],
        ])), MetaInformation::from([]));

        $this->assertNull($response->text);
    }

    public function testTextWithFormatIsKept(): void
    {
        $response = CreateResponse::from(ResponsesPayloadNormalizer::response(self::minimalResponse([
            'text' => ['format' => ['type' => 'text']],
        ])), MetaInformation::from([]));

        $this->assertNotNull($response->text);
    }

    public function testUsageWithoutTokenDetails(): void
    {
        $response = CreateResponse::from(ResponsesPayloadNormalizer::response(self::minimalResponse([
            'usage' => ['input_tokens' => 42, 'output_tokens' => 17, 'total_tokens' => 59],
        ])), MetaInformation::from([]));

        $this->assertNotNull($response->usage);
        $this->assertSame(42, $response->usage->inputTokens);
        $this->assertSame(0, $response->usage->inputTokensDetails->cachedTokens);
        $this->assertSame(0, $response->usage->outputTokensDetails->reasoningTokens);
    }

    public function testUsageWithPartialTokenDetails(): void
    {
        $response = CreateResponse::from(ResponsesPayloadNormalizer::response(self::minimalResponse([
            'usage' => ['input_tokens' => 42, 'input_tokens_details' => [], 'output_tokens' => 17, 'output_tokens_details' => ['reasoning_tokens' => 5], 'total_tokens' => 59],
        ])), MetaInformation::from([]));

        $this->assertSame(0, $response->usage?->inputTokensDetails->cachedTokens);
        $this->assertSame(5, $response->usage?->outputTokensDetails->reasoningTokens);
    }

    public function testErrorEventsAreLeftAlone(): void
    {
        $event = ['type' => 'error', 'error' => ['message' => 'boom']];

        $this->assertSame($event, ResponsesPayloadNormalizer::streamEvent($event));
    }

    public function testReasoningTextDeltaWithoutIndexes(): void
    {
        $parsed = $this->parse([
            'type' => 'response.reasoning_text.delta',
            'item_id' => 'rs_1',
            'delta' => 'Denken',
        ]);

        $this->assertInstanceOf(ReasoningTextDelta::class, $parsed->response);
        $this->assertSame(0, $parsed->response->contentIndex);
        $this->assertSame(0, $parsed->response->outputIndex);
    }

    public function testLifecycleEventsWithoutStatusOrCreatedAt(): void
    {
        $created = $this->parse(['type' => 'response.created', 'response' => ['id' => 'resp_1', 'output' => []]]);
        $completed = $this->parse(['type' => 'response.completed', 'response' => ['id' => 'resp_1', 'output' => []]]);

        $this->assertInstanceOf(StreamingResponse::class, $created->response);
        $this->assertSame('in_progress', $created->response->response->status);
        $this->assertInstanceOf(StreamingResponse::class, $completed->response);
        $this->assertSame('completed', $completed->response->response->status);
        $this->assertSame(0, $completed->response->response->createdAt);
    }
}
