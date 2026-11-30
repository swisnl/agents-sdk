<?php

namespace Swis\Agents\Client\Responses\Output;

use Swis\Agents\Client\Support\Data;

final readonly class OutputReasoning extends OutputItem
{
    /**
     * @param list<string> $summary
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        ?string $id,
        ?string $status,
        public array $summary,
        public string $content,
        public ?string $encryptedContent,
        array $raw,
    ) {
        parent::__construct('reasoning', $id, $status, $raw);
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromData(array $data): self
    {
        $content = isset($data['content']) && is_string($data['content'])
            ? $data['content']
            : implode('', array_map(
                static fn (array $part): string => ContentPart::from($part)->text,
                Data::arrays($data, 'content'),
            ));

        return new self(
            id: Data::nullableString($data, 'id'),
            status: Data::nullableString($data, 'status'),
            summary: array_map(
                static fn (array $part): string => ContentPart::from($part)->text,
                Data::arrays($data, 'summary'),
            ),
            content: $content,
            encryptedContent: Data::nullableString($data, 'encrypted_content'),
            raw: $data,
        );
    }
}
