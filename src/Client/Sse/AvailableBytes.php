<?php

namespace Swis\Agents\Client\Sse;

use Psr\Http\Message\StreamInterface;

/**
 * Reads what a stream has ready. PHP does not return from a larger read on a chunked HTTP response until that many
 * bytes arrived, which holds back events that are already there.
 */
final class AvailableBytes
{
    private const MAX_LENGTH = 8192;

    /**
     * Waits for the first byte only.
     */
    public static function read(StreamInterface $stream): string
    {
        $first = $stream->read(1);

        if ($first === '') {
            return '';
        }

        $buffered = $stream->getMetadata('unread_bytes');

        return is_int($buffered) && $buffered > 0 ? $first.$stream->read(min($buffered, self::MAX_LENGTH)) : $first;
    }
}
