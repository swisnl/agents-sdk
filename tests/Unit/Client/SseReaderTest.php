<?php

namespace Swis\Agents\Tests\Unit\Client;

use GuzzleHttp\Psr7\Stream;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\StreamInterface;
use Swis\Agents\Client\Exceptions\StreamStalledException;
use Swis\Agents\Client\Sse\SseComment;
use Swis\Agents\Client\Sse\SseIdle;
use Swis\Agents\Client\Sse\SseMessage;
use Swis\Agents\Client\Sse\SseReader;
use Swis\Agents\Compat\NormalizingEventStream;
use Swis\Agents\Tests\Fixtures\ScriptedStream;

class SseReaderTest extends TestCase
{
    /**
     * @param list<string|null> $chunks
     * @return list<SseMessage|SseComment|SseIdle>
     */
    private function read(array $chunks, ?float $idleAfter = null, ?\Closure $clock = null, ?\Closure $onRead = null): array
    {
        return iterator_to_array(new SseReader(new ScriptedStream($chunks, $onRead), $idleAfter, clock: $clock, pause: static function (): void {
        }), false);
    }

    public function testParsesMessagesWithEventAndId(): void
    {
        $items = $this->read(["event: response.created\nid: 7\ndata: {\"a\":1}\n\ndata: second\n\n"]);

        $this->assertEquals([
            new SseMessage('{"a":1}', 'response.created', '7'),
            new SseMessage('second', null, '7'),
        ], $items);
    }

    public function testJoinsMultiLineDataAndStripsOneLeadingSpace(): void
    {
        $items = $this->read(["data:line one\ndata:  line two\n\n"]);

        $this->assertEquals([new SseMessage("line one\n line two")], $items);
    }

    public function testHandlesCrLfAndCrLineEndingsSplitAcrossChunks(): void
    {
        $items = $this->read(["data: a\r", "\n\r", "\ndata: b\r\r", 'data: c', "\n\n"]);

        $this->assertEquals([new SseMessage('a'), new SseMessage('b'), new SseMessage('c')], $items);
    }

    public function testYieldsCommentsInOrder(): void
    {
        $items = $this->read([": keepalive\n\n", "data: x\n\n", ":\n"]);

        $this->assertEquals([new SseComment('keepalive'), new SseMessage('x'), new SseComment('')], $items);
    }

    public function testDispatchesTrailingMessageWithoutBlankLine(): void
    {
        $items = $this->read(["data: [DONE]"]);

        $this->assertEquals([new SseMessage('[DONE]')], $items);
    }

    public function testIgnoresUnknownFieldsAndEmptyDispatches(): void
    {
        $items = $this->read(["retry: 1000\nfoo: bar\n\n\n\nevent: only-event\n\n"]);

        $this->assertSame([], $items);
    }

    public function testYieldsIdleHeartbeatsDuringGapsWithoutClosingTheStream(): void
    {
        $now = 0.0;
        $clock = static function () use (&$now): float {
            return $now;
        };
        $onRead = static function (int $read) use (&$now): void {
            $now += 4.0;
        };

        $items = $this->read(["data: a\n\n", '', '', '', '', '', '', '', "data: b\n\n"], 10.0, $clock, $onRead);

        $this->assertEquals(new SseMessage('a'), $items[0]);
        $this->assertEquals(new SseMessage('b'), $items[array_key_last($items)]);

        $idle = array_values(array_filter($items, static fn ($item) => $item instanceof SseIdle));
        $this->assertCount(2, $idle);
        $this->assertEqualsWithDelta(12.0, $idle[0]->seconds, 0.001);
        $this->assertEqualsWithDelta(24.0, $idle[1]->seconds, 0.001);
    }

    public function testNoIdleHeartbeatsWhenDisabled(): void
    {
        $now = 0.0;
        $items = $this->read(["data: a\n\n", '', '', "data: b\n\n"], null, static function () use (&$now): float {
            return $now += 100.0;
        });

        $this->assertCount(2, $items);
    }

    public function testReadTimeoutExceptionsCountAsIdleReads(): void
    {
        $now = 0.0;
        $items = $this->read(["data: a\n\n", null, null, "data: b\n\n"], 1.0, static function () use (&$now): float {
            return $now;
        }, static function () use (&$now): void {
            $now += 1.0;
        });

        $this->assertEquals([new SseMessage('a'), new SseIdle(1.0), new SseIdle(2.0), new SseMessage('b')], $items);
    }

    public function testOtherReadFailuresAreRethrown(): void
    {
        $stream = new class (['data: a']) extends ScriptedStream {
            public function read(int $length): string
            {
                throw new \RuntimeException('Connection reset');
            }
        };

        $this->expectExceptionMessage('Connection reset');

        iterator_to_array(new SseReader($stream));
    }

    public function testStallTimeoutThrowsAfterHeartbeats(): void
    {
        $now = 0.0;
        $reader = new SseReader(
            new ScriptedStream(["data: a\n\n", null, null, null, null, "data: never\n\n"]),
            idleAfterSeconds: 5.0,
            stallTimeoutSeconds: 12.0,
            clock: static function () use (&$now): float {
                return $now;
            },
        );

        $seen = [];

        try {
            foreach ($reader as $item) {
                $seen[] = $item;
                $now += 5.0;
            }
            $this->fail('Expected a StreamStalledException');
        } catch (StreamStalledException $exception) {
            $this->assertEqualsWithDelta(15.0, $exception->silenceSeconds, 0.001);
        }

        $this->assertEquals([new SseMessage('a'), new SseIdle(5.0), new SseIdle(10.0)], $seen);
    }

    public function testBytesResetTheStallTimer(): void
    {
        $now = 0.0;
        $reader = new SseReader(
            new ScriptedStream(["data: a\n\n", null, ": keepalive\n\n", null, "data: b\n\n"]),
            stallTimeoutSeconds: 12.0,
            clock: static function () use (&$now): float {
                return $now += 7.0;
            },
        );

        $this->assertEquals([new SseMessage('a'), new SseComment('keepalive'), new SseMessage('b')], iterator_to_array($reader, false));
    }

    public function testRealSocketReadTimeoutBecomesIdleTicksUntilStalled(): void
    {
        [$writer, $socket] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP) ?: $this->markTestSkipped('No socket pair');
        fwrite($writer, "data: a\n\n");
        stream_set_timeout($socket, 0, 100_000);

        $seen = [];

        try {
            foreach (new SseReader(new Stream($socket), idleAfterSeconds: 0.0, stallTimeoutSeconds: 0.35) as $item) {
                $seen[] = $item;
            }
            $this->fail('Expected a StreamStalledException');
        } catch (StreamStalledException $exception) {
            $this->assertGreaterThanOrEqual(0.35, $exception->silenceSeconds);
        } finally {
            fclose($writer);
        }

        $this->assertEquals(new SseMessage('a'), $seen[0]);
        $this->assertGreaterThanOrEqual(2, count(array_filter($seen, static fn ($item) => $item instanceof SseIdle)));
    }

    #[DataProvider('eventStreams')]
    public function testMessagesFromAChunkedResponseArriveWithoutWaitingForTheNext(\Closure $wrap): void
    {
        [$writer, $socket] = stream_socket_pair(STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP) ?: $this->markTestSkipped('No socket pair');
        stream_filter_append($socket, 'dechunk', STREAM_FILTER_READ);
        stream_set_timeout($socket, 2);

        $started = microtime(true);
        $seen = [];

        foreach (['first', 'second', 'last'] as $data) {
            $messages[] = sprintf("%x\r\n%s\r\n", strlen("data: {$data}\n\n"), "data: {$data}\n\n");
        }

        fwrite($writer, array_shift($messages));

        foreach (new SseReader($wrap(new Stream($socket))) as $item) {
            $seen[] = $item;

            if ($messages !== []) {
                fwrite($writer, array_shift($messages));
            } else {
                fwrite($writer, "0\r\n\r\n");
                fclose($writer);
            }
        }

        $this->assertEquals([new SseMessage('first'), new SseMessage('second'), new SseMessage('last')], $seen);
        $this->assertLessThan(1.0, microtime(true) - $started);
    }

    /**
     * @return iterable<string, array{\Closure(StreamInterface): StreamInterface}>
     */
    public static function eventStreams(): iterable
    {
        yield 'plain' => [static fn (StreamInterface $stream): StreamInterface => $stream];
        yield 'normalized' => [static fn (StreamInterface $stream): StreamInterface => new NormalizingEventStream($stream)];
    }
}
