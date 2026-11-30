<?php

namespace Swis\Agents\Client\Responses;

use Swis\Agents\Client\Responses\Output\OutputItem;
use Swis\Agents\Client\Responses\Output\OutputMessage;
use Swis\Agents\Client\Support\Data;

final readonly class Response
{
    /**
     * @param list<OutputItem> $output
     * @param array<array-key, mixed>|null $error
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public string $id = '',
        public string $status = 'completed',
        public string $model = '',
        public int $createdAt = 0,
        public array $output = [],
        public ?Usage $usage = null,
        public ?string $previousResponseId = null,
        public ?array $error = null,
        public array $raw = [],
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function from(array $data): self
    {
        $usage = Data::nullableArray($data, 'usage');

        return new self(
            id: Data::string($data, 'id'),
            status: Data::string($data, 'status', 'completed'),
            model: Data::string($data, 'model'),
            createdAt: Data::int($data, 'created_at'),
            output: array_map(OutputItem::from(...), Data::arrays($data, 'output')),
            usage: $usage === null ? null : Usage::from($usage),
            previousResponseId: Data::nullableString($data, 'previous_response_id'),
            error: Data::nullableArray($data, 'error'),
            raw: $data,
        );
    }

    public function outputText(): string
    {
        return implode('', array_map(
            static fn (OutputMessage $message): string => $message->text(),
            array_values(array_filter($this->output, static fn (OutputItem $item): bool => $item instanceof OutputMessage)),
        ));
    }
}
