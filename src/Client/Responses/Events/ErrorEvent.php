<?php

namespace Swis\Agents\Client\Responses\Events;

use Swis\Agents\Client\Support\Data;

final readonly class ErrorEvent extends Event
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        string $type,
        int $sequenceNumber,
        public ?string $code,
        public string $message,
        public ?string $param,
        array $raw,
    ) {
        parent::__construct($type, $sequenceNumber, $raw);
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromData(string $type, array $data): self
    {
        $error = Data::nullableArray($data, 'error') ?? $data;

        return new self(
            $type,
            Data::int($data, 'sequence_number'),
            Data::nullableString($error, 'code') ?? Data::nullableString($error, 'type'),
            Data::string($error, 'message', 'Unknown error'),
            Data::nullableString($error, 'param'),
            $data,
        );
    }
}
