<?php

namespace Swis\Agents\Client\Responses\Events;

/**
 * Emitted for SSE comments, keepalive data events and idle gaps in the stream,
 * so consumers can keep their own downstream connection alive.
 */
final readonly class Heartbeat extends Event
{
    public const COMMENT = 'comment';
    public const KEEPALIVE = 'keepalive';
    public const IDLE = 'idle';

    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(
        public string $reason,
        public float $idleSeconds = 0.0,
        public ?string $comment = null,
        array $raw = [],
    ) {
        parent::__construct('heartbeat', 0, $raw);
    }
}
