<?php

namespace Swis\Agents\Client\Responses\Output;

use Swis\Agents\Client\Support\Data;

final readonly class OutputMessage extends OutputItem
{
    /**
     * @param list<ContentPart> $content
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        ?string $id,
        ?string $status,
        public string $role,
        public array $content,
        array $raw,
    ) {
        parent::__construct('message', $id, $status, $raw);
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromData(array $data): self
    {
        $content = isset($data['content']) && is_string($data['content'])
            ? [new ContentPart(text: $data['content'])]
            : array_map(ContentPart::from(...), Data::arrays($data, 'content'));

        return new self(
            id: Data::nullableString($data, 'id'),
            status: Data::nullableString($data, 'status'),
            role: Data::string($data, 'role', 'assistant'),
            content: $content,
            raw: $data,
        );
    }

    public function text(): string
    {
        return implode('', array_map(
            static fn (ContentPart $part): string => $part->type === 'refusal' ? '' : $part->text,
            $this->content,
        ));
    }
}
