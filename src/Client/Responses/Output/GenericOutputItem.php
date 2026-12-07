<?php

namespace Swis\Agents\Client\Responses\Output;

use Swis\Agents\Client\Support\Data;

final readonly class GenericOutputItem extends OutputItem
{
    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromData(array $data): self
    {
        return new self(
            type: Data::string($data, 'type', 'unknown'),
            id: Data::nullableString($data, 'id'),
            status: Data::nullableString($data, 'status'),
            raw: $data,
        );
    }
}
