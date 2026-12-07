<?php

namespace Swis\Agents\Client\Responses\Output;

use Swis\Agents\Client\Support\Data;

abstract readonly class OutputItem
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public string $type,
        public ?string $id,
        public ?string $status,
        public array $raw,
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function from(array $data): OutputItem
    {
        return match (Data::string($data, 'type')) {
            'message' => OutputMessage::fromData($data),
            'reasoning' => OutputReasoning::fromData($data),
            'function_call' => OutputFunctionCall::fromData($data),
            default => GenericOutputItem::fromData($data),
        };
    }
}
