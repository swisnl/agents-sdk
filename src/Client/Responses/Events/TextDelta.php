<?php

namespace Swis\Agents\Client\Responses\Events;

use Swis\Agents\Client\Support\Data;

final readonly class TextDelta extends Event
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        string $type,
        int $sequenceNumber,
        public string $itemId,
        public int $outputIndex,
        public int $contentIndex,
        public string $delta,
        array $raw,
    ) {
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
            Data::string($data, 'item_id'),
            Data::int($data, 'output_index'),
            Data::int($data, 'content_index'),
            Data::string($data, 'delta'),
            $data,
        );
    }
}
