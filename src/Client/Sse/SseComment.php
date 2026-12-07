<?php

namespace Swis\Agents\Client\Sse;

final readonly class SseComment
{
    public function __construct(public string $text)
    {
    }
}
