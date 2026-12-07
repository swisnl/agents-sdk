<?php

namespace Swis\Agents\Client\Responses\Events;

use Swis\Agents\Client\Support\Data;

final readonly class ReasoningDelta extends Event
{
    public const SUMMARY = 'summary';
    public const TEXT = 'text';

    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        string $type,
        int $sequenceNumber,
        public string $kind,
        public string $itemId,
        public int $outputIndex,
        public int $index,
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
        $isSummary = str_starts_with($type, 'response.reasoning_summary_');

        return new self(
            $type,
            Data::int($data, 'sequence_number'),
            $isSummary ? self::SUMMARY : self::TEXT,
            Data::string($data, 'item_id'),
            Data::int($data, 'output_index'),
            Data::int($data, $isSummary ? 'summary_index' : 'content_index'),
            Data::string($data, 'delta'),
            $data,
        );
    }
}
