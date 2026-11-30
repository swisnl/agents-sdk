<?php

namespace Swis\Agents\Client\Responses;

use Swis\Agents\Client\Support\Data;

final readonly class Usage
{
    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public int $inputTokens = 0,
        public int $outputTokens = 0,
        public int $totalTokens = 0,
        public int $cachedTokens = 0,
        public int $reasoningTokens = 0,
        public array $raw = [],
    ) {
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function from(array $data): self
    {
        $input = Data::int($data, 'input_tokens', Data::int($data, 'prompt_tokens'));
        $output = Data::int($data, 'output_tokens', Data::int($data, 'completion_tokens'));

        return new self(
            inputTokens: $input,
            outputTokens: $output,
            totalTokens: Data::int($data, 'total_tokens', $input + $output),
            cachedTokens: Data::int(Data::array($data, 'input_tokens_details'), 'cached_tokens'),
            reasoningTokens: Data::int(Data::array($data, 'output_tokens_details'), 'reasoning_tokens'),
            raw: $data,
        );
    }
}
