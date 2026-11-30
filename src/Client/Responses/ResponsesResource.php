<?php

namespace Swis\Agents\Client\Responses;

use JsonException;
use Swis\Agents\Client\Client;
use Swis\Agents\Client\Exceptions\ApiException;
use Swis\Agents\Client\Sse\SseReader;
use Swis\Agents\Interfaces\ResponsesClient;

final class ResponsesResource implements ResponsesClient
{
    public function __construct(private readonly Client $client)
    {
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, string> $headers Extra headers for this request only.
     *
     * @throws ApiException
     * @throws JsonException
     */
    public function create(array $payload, array $headers = []): Response
    {
        unset($payload['stream']);

        $response = $this->client->send($this->client->jsonRequest('POST', 'responses', $payload, $headers));
        $body = (string) $response->getBody();

        try {
            $decoded = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            throw new ApiException('Response body is not valid JSON: '.mb_substr($body, 0, 200), $response->getStatusCode(), null, null, $body);
        }

        return Response::from(is_array($decoded) ? $decoded : []);
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, string> $headers Extra headers for this request only.
     *
     * @throws ApiException
     * @throws JsonException
     */
    public function createStreamed(array $payload, array $headers = []): EventStream
    {
        $payload['stream'] = true;

        $request = $this->client->jsonRequest('POST', 'responses', $payload, $headers)
            ->withHeader('Accept', 'text/event-stream');

        $response = $this->client->stream($request);

        return new EventStream(
            new SseReader($response->getBody(), $this->client->idleHeartbeatSeconds, $this->client->stallTimeoutSeconds),
            $response,
        );
    }
}
