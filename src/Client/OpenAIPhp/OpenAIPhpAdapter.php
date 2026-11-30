<?php

namespace Swis\Agents\Client\OpenAIPhp;

use Generator;
use OpenAI\Contracts\ClientContract;
use OpenAI\Responses\Responses\CreateStreamedResponse;
use Swis\Agents\Client\Responses\Events\Event;
use Swis\Agents\Client\Responses\Events\ResponseEvent;
use Swis\Agents\Client\Responses\Response;
use Swis\Agents\Interfaces\ResponsesClient;
use WeakMap;

/**
 * Runs Responses requests through openai-php/client and converts its DTOs into
 * the SDK's value objects, keeping the original DTO for onStreamEvent observers.
 */
final class OpenAIPhpAdapter implements ResponsesClient
{
    /** @var WeakMap<Event, CreateStreamedResponse> */
    private WeakMap $originals;

    public function __construct(private readonly ClientContract $client)
    {
        $this->originals = new WeakMap();
    }

    public function client(): ClientContract
    {
        return $this->client;
    }

    public function create(array $payload): Response
    {
        return Response::from($this->client->responses()->create($payload)->toArray());
    }

    /**
     * @return Generator<int, Event>
     */
    public function createStreamed(array $payload): Generator
    {
        return $this->events($this->client->responses()->createStreamed($payload));
    }

    public function original(Event $event): ?CreateStreamedResponse
    {
        return $this->originals[$event] ?? null;
    }

    public static function eventFrom(CreateStreamedResponse $response): Event
    {
        $data = $response->response->toArray();

        if (in_array($response->event, ResponseEvent::TYPES, true) && ! isset($data['response'])) {
            $data = ['response' => $data];
        }

        $data['type'] = $response->event;

        return Event::from($data);
    }

    /**
     * @param iterable<CreateStreamedResponse> $stream
     * @return Generator<int, Event>
     */
    private function events(iterable $stream): Generator
    {
        foreach ($stream as $response) {
            $event = self::eventFrom($response);
            $this->originals[$event] = $response;

            yield $event;
        }
    }
}
