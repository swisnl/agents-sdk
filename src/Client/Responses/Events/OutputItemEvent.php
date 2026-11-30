<?php

namespace Swis\Agents\Client\Responses\Events;

use Swis\Agents\Client\Responses\Output\OutputItem;
use Swis\Agents\Client\Support\Data;

final readonly class OutputItemEvent extends Event
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(string $type, int $sequenceNumber, public int $outputIndex, public OutputItem $item, array $raw)
    {
        parent::__construct($type, $sequenceNumber, $raw);
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromData(string $type, array $data): self
    {
        return new self(
            $type,
            Data::int($data, 'sequence_number'),
            Data::int($data, 'output_index'),
            OutputItem::from(Data::array($data, 'item')),
            $data,
        );
    }

    public function isDone(): bool
    {
        return $this->type === 'response.output_item.done';
    }
}
