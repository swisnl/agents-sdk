<?php

namespace Swis\Agents\Client\Sse;

final readonly class SseMessage
{
    public function __construct(
        public string $data,
        public ?string $event = null,
        public ?string $id = null,
    ) {
    }
}
