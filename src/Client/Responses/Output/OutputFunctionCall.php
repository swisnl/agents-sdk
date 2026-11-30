<?php

namespace Swis\Agents\Client\Responses\Output;

use Swis\Agents\Client\Support\Data;

final readonly class OutputFunctionCall extends OutputItem
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        ?string $id,
        ?string $status,
        public string $callId,
        public string $name,
        public string $arguments,
        array $raw,
    ) {
        parent::__construct('function_call', $id, $status, $raw);
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromData(array $data): self
    {
        $id = Data::nullableString($data, 'id');
        $arguments = $data['arguments'] ?? '';

        return new self(
            id: $id,
            status: Data::nullableString($data, 'status'),
            callId: Data::nullableString($data, 'call_id') ?? $id ?? '',
            name: Data::string($data, 'name'),
            arguments: is_array($arguments) ? (string) json_encode($arguments) : Data::string($data, 'arguments'),
            raw: $data,
        );
    }
}
