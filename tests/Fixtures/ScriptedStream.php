<?php

namespace Swis\Agents\Tests\Fixtures;

use Psr\Http\Message\StreamInterface;
use RuntimeException;

/**
 * Read-only stream that returns the given chunks one read at a time. An empty
 * string chunk simulates a read that returned nothing; a null chunk simulates a
 * read that hit its timeout and threw, the way Guzzle's stream does.
 */
class ScriptedStream implements StreamInterface
{
    public int $reads = 0;

    private bool $timedOut = false;

    /**
     * @param list<string|null> $chunks
     * @param (\Closure(int): void)|null $onRead
     */
    public function __construct(private array $chunks, private ?\Closure $onRead = null)
    {
    }

    public function __toString(): string
    {
        return $this->getContents();
    }

    public function close(): void
    {
    }

    public function detach()
    {
        return null;
    }

    public function getSize(): ?int
    {
        return null;
    }

    public function tell(): int
    {
        return 0;
    }

    public function eof(): bool
    {
        return $this->chunks === [];
    }

    public function isSeekable(): bool
    {
        return false;
    }

    public function seek(int $offset, int $whence = SEEK_SET): void
    {
        throw new RuntimeException('Not seekable');
    }

    public function rewind(): void
    {
        throw new RuntimeException('Not seekable');
    }

    public function isWritable(): bool
    {
        return false;
    }

    public function write(string $string): int
    {
        throw new RuntimeException('Not writable');
    }

    public function isReadable(): bool
    {
        return true;
    }

    public function read(int $length): string
    {
        $this->reads++;
        if ($this->onRead !== null) {
            ($this->onRead)($this->reads);
        }

        $chunk = array_shift($this->chunks);
        $this->timedOut = $chunk === null;
        if ($chunk === null) {
            throw new RuntimeException('Unable to read from stream');
        }

        return $chunk;
    }

    public function getContents(): string
    {
        $contents = '';
        while (! $this->eof()) {
            $contents .= $this->read(8192);
        }

        return $contents;
    }

    public function getMetadata(?string $key = null)
    {
        $metadata = ['timed_out' => $this->timedOut];

        return $key === null ? $metadata : ($metadata[$key] ?? null);
    }
}
