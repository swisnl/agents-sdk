<?php

namespace Swis\Agents\Compat;

/**
 * Fills in fields that OpenAI-compatible gateways (LiteLLM, vLLM) omit or rename
 * in Responses API payloads, so strict parsers such as openai-php accept them.
 */
final class ResponsesPayloadNormalizer
{
    private const RENAMED_EVENTS = [
        'response.reasoning_part.added' => 'response.reasoning_summary_part.added',
        'response.reasoning_part.done' => 'response.reasoning_summary_part.done',
    ];

    private const SUMMARY_INDEXED_EVENTS = [
        'response.reasoning_summary_part.added',
        'response.reasoning_summary_part.done',
        'response.reasoning_summary_text.delta',
        'response.reasoning_summary_text.done',
    ];

    private const CONTENT_INDEXED_PREFIXES = [
        'response.output_text.',
        'response.content_part.',
        'response.reasoning_text.',
        'response.refusal.',
    ];

    private const ITEM_SCOPED_PREFIXES = [
        'response.output_text.',
        'response.content_part.',
        'response.reasoning_text.',
        'response.reasoning_summary_',
        'response.refusal.',
        'response.function_call_arguments.',
    ];

    private const KNOWN_CONTENT_TYPES = ['output_text', 'refusal'];

    private const LIFECYCLE_STATUS = [
        'response.created' => 'in_progress',
        'response.queued' => 'queued',
        'response.in_progress' => 'in_progress',
        'response.completed' => 'completed',
        'response.failed' => 'failed',
        'response.incomplete' => 'incomplete',
    ];

    public static function eventType(string $type): string
    {
        return self::RENAMED_EVENTS[$type] ?? $type;
    }

    /**
     * @param array<array-key, mixed> $event
     * @return array<array-key, mixed>
     */
    public static function streamEvent(array $event): array
    {
        if (! isset($event['type']) || ! is_string($event['type'])) {
            return $event;
        }

        $event['type'] = self::eventType($event['type']);

        if (isset($event['error'])) {
            return $event;
        }

        $event['sequence_number'] ??= 0;

        if (in_array($event['type'], self::SUMMARY_INDEXED_EVENTS, true)) {
            $event['summary_index'] ??= 0;
        }

        if (self::startsWithAny($event['type'], self::ITEM_SCOPED_PREFIXES)) {
            $event['item_id'] ??= '';
            $event['output_index'] ??= 0;
        }

        if (self::startsWithAny($event['type'], self::CONTENT_INDEXED_PREFIXES)) {
            $event['content_index'] ??= 0;
        }

        if (isset($event['part']) && is_array($event['part']) && str_starts_with($event['type'], 'response.content_part.')) {
            $event['part'] = self::contentPart($event['part']);
        }

        if (isset($event['response']) && is_array($event['response'])) {
            $response = $event['response'];
            $response['status'] ??= self::LIFECYCLE_STATUS[$event['type']] ?? 'completed';
            $event['response'] = self::response($response);
        }

        if (isset($event['item']) && is_array($event['item'])) {
            $event['item'] = self::outputItem($event['item']);
        }

        return $event;
    }

    /**
     * @param list<string> $prefixes
     */
    private static function startsWithAny(string $type, array $prefixes): bool
    {
        foreach ($prefixes as $prefix) {
            if (str_starts_with($type, $prefix)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<array-key, mixed> $response
     * @return array<array-key, mixed>
     */
    public static function response(array $response): array
    {
        $response['id'] ??= '';
        $response['object'] ??= 'response';
        $response['created_at'] ??= 0;
        $response['status'] ??= 'completed';
        $response['model'] ??= '';
        $response['tool_choice'] ??= 'auto';
        $response['parallel_tool_calls'] ??= true;
        $response['tools'] = array_map(
            static fn (mixed $tool): mixed => is_array($tool) ? self::tool($tool) : $tool,
            is_array($response['tools'] ?? null) ? $response['tools'] : [],
        );
        $response['output'] = array_map(
            static fn (mixed $item): mixed => is_array($item) ? self::outputItem($item) : $item,
            is_array($response['output'] ?? null) ? $response['output'] : [],
        );

        if (array_key_exists('text', $response) && ! isset($response['text']['format'])) {
            unset($response['text']);
        }

        if (isset($response['usage']) && is_array($response['usage'])) {
            $response['usage'] = self::usage($response['usage']);
        }

        return $response;
    }

    /**
     * @param array<array-key, mixed> $tool
     * @return array<array-key, mixed>
     */
    public static function tool(array $tool): array
    {
        if (($tool['type'] ?? null) === 'function') {
            $tool['parameters'] ??= [];
            $tool['strict'] ??= false;
        }

        return $tool;
    }

    /**
     * @param array<array-key, mixed> $item
     * @return array<array-key, mixed>
     */
    public static function outputItem(array $item): array
    {
        $type = $item['type'] ?? null;

        if ($type === 'reasoning') {
            $item['summary'] = is_array($item['summary'] ?? null) ? $item['summary'] : [];
        }

        if ($type === 'message' && is_array($item['content'] ?? null)) {
            $item['content'] = array_map(
                static fn (mixed $part): mixed => is_array($part) ? self::contentPart($part) : $part,
                $item['content'],
            );
        }

        return $item;
    }

    /**
     * @param array<array-key, mixed> $part
     * @return array<array-key, mixed>
     */
    public static function contentPart(array $part): array
    {
        if (! in_array($part['type'] ?? null, self::KNOWN_CONTENT_TYPES, true)) {
            return [
                'type' => 'output_text',
                'text' => $part['text'] ?? $part['reasoning'] ?? '',
                'annotations' => [],
            ];
        }

        if ($part['type'] === 'output_text') {
            $part['text'] ??= '';
            $part['annotations'] ??= [];
        }

        return $part;
    }

    /**
     * @param array<array-key, mixed> $usage
     * @return array<array-key, mixed>
     */
    public static function usage(array $usage): array
    {
        $usage['input_tokens'] ??= 0;
        $usage['output_tokens'] ??= 0;
        $usage['total_tokens'] ??= 0;

        $inputDetails = is_array($usage['input_tokens_details'] ?? null) ? $usage['input_tokens_details'] : [];
        $inputDetails['cached_tokens'] ??= 0;
        $usage['input_tokens_details'] = $inputDetails;

        $outputDetails = is_array($usage['output_tokens_details'] ?? null) ? $usage['output_tokens_details'] : [];
        $outputDetails['reasoning_tokens'] ??= 0;
        $usage['output_tokens_details'] = $outputDetails;

        return $usage;
    }
}
