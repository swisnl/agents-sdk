<?php

namespace Swis\Agents\Client\Responses\Events;

use Swis\Agents\Client\Support\Data;

abstract readonly class Event
{
    private const RENAMED = [
        'response.reasoning_part.added' => 'response.reasoning_summary_part.added',
        'response.reasoning_part.done' => 'response.reasoning_summary_part.done',
    ];

    private const KEEPALIVE_TYPES = ['ping', 'keepalive', 'keep_alive', 'response.keep_alive', 'response.keepalive'];

    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public string $type,
        public int $sequenceNumber,
        public array $raw,
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function from(array $data, ?string $sseEvent = null): Event
    {
        $type = Data::nullableString($data, 'type') ?? $sseEvent ?? (isset($data['error']) ? 'error' : 'unknown');
        $type = self::RENAMED[$type] ?? $type;

        if (in_array($type, self::KEEPALIVE_TYPES, true)) {
            return new Heartbeat(Heartbeat::KEEPALIVE, 0.0, null, $data);
        }

        return match (true) {
            in_array($type, ResponseEvent::TYPES, true) => ResponseEvent::fromData($type, $data),
            $type === 'response.output_item.added', $type === 'response.output_item.done' => OutputItemEvent::fromData($type, $data),
            $type === 'response.content_part.added', $type === 'response.content_part.done' => ContentPartEvent::fromData($type, $data),
            $type === 'response.output_text.delta' => TextDelta::fromData($type, $data),
            $type === 'response.output_text.done' => TextDone::fromData($type, $data),
            $type === 'response.reasoning_summary_text.delta', $type === 'response.reasoning_text.delta' => ReasoningDelta::fromData($type, $data),
            $type === 'response.reasoning_summary_text.done', $type === 'response.reasoning_text.done' => ReasoningDone::fromData($type, $data),
            $type === 'response.reasoning_summary_part.added', $type === 'response.reasoning_summary_part.done' => ReasoningPartEvent::fromData($type, $data),
            $type === 'response.function_call_arguments.delta' => FunctionCallArgumentsDelta::fromData($type, $data),
            $type === 'response.function_call_arguments.done' => FunctionCallArgumentsDone::fromData($type, $data),
            $type === 'error' => ErrorEvent::fromData($type, $data),
            default => new GenericEvent($type, Data::int($data, 'sequence_number'), $data),
        };
    }
}
