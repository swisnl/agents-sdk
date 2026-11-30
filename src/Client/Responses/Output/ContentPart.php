<?php

namespace Swis\Agents\Client\Responses\Output;

use Swis\Agents\Client\Support\Data;

final readonly class ContentPart
{
    /**
     * @param array<array-key, mixed> $annotations
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public string $type = 'output_text',
        public string $text = '',
        public array $annotations = [],
        public array $raw = [],
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function from(array $data): self
    {
        return new self(
            type: Data::string($data, 'type', 'output_text'),
            text: Data::nullableString($data, 'text') ?? Data::nullableString($data, 'refusal') ?? Data::string($data, 'reasoning'),
            annotations: Data::array($data, 'annotations'),
            raw: $data,
        );
    }
}
