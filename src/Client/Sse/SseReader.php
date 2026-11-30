<?php

namespace Swis\Agents\Client\Sse;

use Closure;
use Generator;
use IteratorAggregate;
use Psr\Http\Message\StreamInterface;
use RuntimeException;
use Swis\Agents\Client\Exceptions\StreamStalledException;

/**
 * Server-Sent Events reader that surfaces comments and idle gaps instead of
 * silently skipping them, so callers can keep downstream connections alive.
 *
 * @implements IteratorAggregate<int, SseMessage|SseComment|SseIdle>
 */
final class SseReader implements IteratorAggregate
{
    private const CHUNK_SIZE = 8192;

    /** @var Closure(): float */
    private readonly Closure $clock;

    /** @var Closure(): void */
    private readonly Closure $pause;

    private string $buffer = '';

    /** @var list<string> */
    private array $data = [];

    private ?string $event = null;

    private ?string $lastId = null;

    /**
     * @param float|null $idleAfterSeconds Minimum silence between two SseIdle ticks; null disables them.
     * @param float|null $stallTimeoutSeconds Throw StreamStalledException after this much silence; null never gives up.
     * @param (Closure(): float)|null $clock
     * @param (Closure(): void)|null $pause Called after an empty read that did not time out, to avoid spinning on non-blocking streams.
     */
    public function __construct(
        private readonly StreamInterface $stream,
        private readonly ?float $idleAfterSeconds = null,
        private readonly ?float $stallTimeoutSeconds = null,
        ?Closure $clock = null,
        ?Closure $pause = null,
    ) {
        $this->clock = $clock ?? static fn (): float => microtime(true);
        $this->pause = $pause ?? static function (): void {
            usleep(20_000);
        };
    }

    /**
     * @return Generator<int, SseMessage|SseComment|SseIdle>
     *
     * @throws StreamStalledException
     */
    public function getIterator(): Generator
    {
        $lastByteAt = ($this->clock)();
        $lastSignalAt = $lastByteAt;

        while (! $this->stream->eof()) {
            $chunk = $this->readChunk();

            if ($chunk === null || $chunk === '') {
                $now = ($this->clock)();
                $silence = $now - $lastByteAt;

                if ($this->stallTimeoutSeconds !== null && $silence >= $this->stallTimeoutSeconds) {
                    throw new StreamStalledException($silence);
                }

                if ($this->idleAfterSeconds !== null && $now - $lastSignalAt >= $this->idleAfterSeconds) {
                    $lastSignalAt = $now;

                    yield new SseIdle($silence);
                }

                if ($chunk === '') {
                    ($this->pause)();
                }

                continue;
            }

            $lastByteAt = $lastSignalAt = ($this->clock)();
            $this->buffer .= $chunk;

            foreach ($this->drainLines(false) as $line) {
                $item = $this->processLine($line);
                if ($item !== null) {
                    yield $item;
                }
            }
        }

        foreach ($this->drainLines(true) as $line) {
            $item = $this->processLine($line);
            if ($item !== null) {
                yield $item;
            }
        }

        $item = $this->dispatch();
        if ($item !== null) {
            yield $item;
        }
    }

    /**
     * Returns null when the read hit the HTTP client's read_timeout. Guzzle throws in that case and
     * leaves the stream usable, so it is an idle gap, not a failure.
     */
    private function readChunk(): ?string
    {
        try {
            return $this->stream->read(self::CHUNK_SIZE);
        } catch (RuntimeException $exception) {
            if ($this->stream->getMetadata('timed_out') === true && ! $this->stream->eof()) {
                return null;
            }

            throw $exception;
        }
    }

    public function lastEventId(): ?string
    {
        return $this->lastId;
    }

    /**
     * @return list<string>
     */
    private function drainLines(bool $atEnd): array
    {
        $lines = [];

        while (preg_match('/\r\n|\r|\n/', $this->buffer, $match, PREG_OFFSET_CAPTURE) === 1) {
            [$separator, $offset] = $match[0];

            if (! $atEnd && $separator === "\r" && $offset === strlen($this->buffer) - 1) {
                break;
            }

            $lines[] = substr($this->buffer, 0, $offset);
            $this->buffer = substr($this->buffer, $offset + strlen($separator));
        }

        if ($atEnd && $this->buffer !== '') {
            $lines[] = $this->buffer;
            $this->buffer = '';
        }

        return $lines;
    }

    private function processLine(string $line): SseMessage|SseComment|null
    {
        if ($line === '') {
            return $this->dispatch();
        }

        if ($line[0] === ':') {
            return new SseComment(ltrim(substr($line, 1)));
        }

        $colon = strpos($line, ':');
        $field = $colon === false ? $line : substr($line, 0, $colon);
        $value = $colon === false ? '' : substr($line, $colon + 1);
        if (str_starts_with($value, ' ')) {
            $value = substr($value, 1);
        }

        match ($field) {
            'data' => $this->data[] = $value,
            'event' => $this->event = $value,
            'id' => $this->lastId = $value,
            default => null,
        };

        return null;
    }

    private function dispatch(): ?SseMessage
    {
        if ($this->data === []) {
            $this->event = null;

            return null;
        }

        $message = new SseMessage(implode("\n", $this->data), $this->event, $this->lastId);
        $this->data = [];
        $this->event = null;

        return $message;
    }
}
