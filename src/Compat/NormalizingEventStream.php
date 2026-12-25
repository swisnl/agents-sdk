<?php

namespace Swis\Agents\Compat;

use Psr\Http\Message\StreamInterface;
use RuntimeException;
use Swis\Agents\Client\Sse\AvailableBytes;

final class NormalizingEventStream implements StreamInterface
{
    private const CHUNK_SIZE = 8192;

    private string $pending = '';

    private string $output = '';

    private int $position = 0;

    public function __construct(private readonly StreamInterface $inner)
    {
    }

    public function __toString(): string
    {
        try {
            return $this->getContents();
        } catch (RuntimeException) {
            return '';
        }
    }

    public function close(): void
    {
        $this->inner->close();
    }

    public function detach()
    {
        return $this->inner->detach();
    }

    public function getSize(): ?int
    {
        return null;
    }

    public function tell(): int
    {
        return $this->position;
    }

    public function eof(): bool
    {
        return $this->output === '' && $this->pending === '' && $this->inner->eof();
    }

    public function isSeekable(): bool
    {
        return false;
    }

    public function seek(int $offset, int $whence = SEEK_SET): void
    {
        throw new RuntimeException('Stream is not seekable');
    }

    public function rewind(): void
    {
        throw new RuntimeException('Stream is not seekable');
    }

    public function isWritable(): bool
    {
        return false;
    }

    public function write(string $string): int
    {
        throw new RuntimeException('Stream is not writable');
    }

    public function isReadable(): bool
    {
        return true;
    }

    public function read(int $length): string
    {
        while ($this->output === '' && ! $this->inner->eof()) {
            $this->pending .= AvailableBytes::read($this->inner);
            $this->drainCompleteLines();
        }

        if ($this->output === '' && $this->pending !== '' && $this->inner->eof()) {
            $this->output = self::rewriteLine($this->pending);
            $this->pending = '';
        }

        $chunk = substr($this->output, 0, $length);
        $this->output = substr($this->output, strlen($chunk));
        $this->position += strlen($chunk);

        return $chunk;
    }

    public function getContents(): string
    {
        $contents = '';
        while (! $this->eof()) {
            $contents .= $this->read(self::CHUNK_SIZE);
        }

        return $contents;
    }

    public function getMetadata(?string $key = null)
    {
        if ($key === 'unread_bytes') {
            return strlen($this->output);
        }

        $metadata = $this->inner->getMetadata($key);

        return $key === null && is_array($metadata) ? [...$metadata, 'unread_bytes' => strlen($this->output)] : $metadata;
    }

    private function drainCompleteLines(): void
    {
        while (($newline = strpos($this->pending, "\n")) !== false) {
            $this->output .= self::rewriteLine(substr($this->pending, 0, $newline + 1));
            $this->pending = substr($this->pending, $newline + 1);
        }
    }

    public static function rewriteLine(string $line): string
    {
        $body = rtrim($line, "\r\n");
        $ending = substr($line, strlen($body));

        if (str_starts_with($body, 'event:')) {
            return 'event: '.ResponsesPayloadNormalizer::eventType(trim(substr($body, 6))).$ending;
        }

        if (! str_starts_with($body, 'data:')) {
            return $line;
        }

        $decoded = json_decode(substr($body, 5), true);
        if (! is_array($decoded)) {
            return $line;
        }

        $encoded = json_encode(
            ResponsesPayloadNormalizer::streamEvent($decoded),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION
        );

        return $encoded === false ? $line : 'data: '.$encoded.$ending;
    }
}
