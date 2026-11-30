<?php

namespace Swis\Agents\Client\Sse;

final readonly class SseIdle
{
    public function __construct(public float $seconds)
    {
    }
}
