<?php

namespace Swis\Agents\Client\Responses;

use Generator;
use IteratorAggregate;
use Psr\Http\Message\ResponseInterface;
use Swis\Agents\Client\Responses\Events\Event;
use Swis\Agents\Client\Responses\Events\GenericEvent;
use Swis\Agents\Client\Responses\Events\Heartbeat;
use Swis\Agents\Client\Sse\SseComment;
use Swis\Agents\Client\Sse\SseIdle;
use Swis\Agents\Client\Sse\SseReader;

/**
 * @implements IteratorAggregate<int, Event>
 */
final class EventStream implements IteratorAggregate
{
    public function __construct(
        private readonly SseReader $reader,
        public readonly ?ResponseInterface $httpResponse = null,
    ) {
    }

    /**
     * @return Generator<int, Event>
     */
    public function getIterator(): Generator
    {
        foreach ($this->reader as $item) {
            if ($item instanceof SseComment) {
                yield new Heartbeat(Heartbeat::COMMENT, 0.0, $item->text);

                continue;
            }

            if ($item instanceof SseIdle) {
                yield new Heartbeat(Heartbeat::IDLE, $item->seconds);

                continue;
            }

            // Some servers send one JSON document per data line without blank lines in between.
            $decoded = json_decode($item->data, true);
            $documents = is_array($decoded) ? [$item->data] : explode("\n", $item->data);

            foreach ($documents as $data) {
                if (trim($data) === '[DONE]') {
                    return;
                }

                $decoded = json_decode($data, true);

                yield is_array($decoded)
                    ? Event::from($decoded, $item->event)
                    : new GenericEvent($item->event ?? 'unparsable', 0, ['data' => $data]);
            }
        }
    }
}
