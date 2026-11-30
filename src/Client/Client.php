<?php

namespace Swis\Agents\Client;

use Closure;
use GuzzleHttp\ClientInterface as GuzzleClientInterface;
use Http\Discovery\Psr17FactoryDiscovery;
use Http\Discovery\Psr18ClientDiscovery;
use JsonException;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestFactoryInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;
use Swis\Agents\Client\Exceptions\ApiException;
use Swis\Agents\Client\Responses\ResponsesResource;

/**
 * Thin client for OpenAI-compatible APIs (OpenAI, Azure OpenAI, LiteLLM, vLLM).
 *
 * Timeouts belong to the HTTP client you pass in: set Guzzle's read_timeout to the
 * interval at which you want idle heartbeats while a stream is quiet.
 */
final class Client
{
    private readonly string $baseUri;

    private readonly ClientInterface $httpClient;

    private readonly RequestFactoryInterface $requestFactory;

    private readonly StreamFactoryInterface $streamFactory;

    /** @var Closure(RequestInterface): ResponseInterface */
    private readonly Closure $streamHandler;

    /**
     * @param array<string, string> $headers Extra headers sent with every request.
     * @param array<string, string> $query Extra query parameters, e.g. Azure's api-version.
     * @param (Closure(RequestInterface): ResponseInterface)|null $streamHandler Sends a request without buffering the body.
     * @param float|null $idleHeartbeatSeconds Minimum silence between two idle Heartbeat events; null disables them.
     * @param float|null $stallTimeoutSeconds Throw StreamStalledException after this much silence; null never gives up.
     */
    public function __construct(
        string $baseUri = 'https://api.openai.com/v1',
        private readonly ?string $apiKey = null,
        private array $headers = [],
        private readonly array $query = [],
        ?ClientInterface $httpClient = null,
        ?RequestFactoryInterface $requestFactory = null,
        ?StreamFactoryInterface $streamFactory = null,
        ?Closure $streamHandler = null,
        public readonly ?float $idleHeartbeatSeconds = 1.0,
        public readonly ?float $stallTimeoutSeconds = null,
    ) {
        $this->baseUri = rtrim(str_contains($baseUri, '://') ? $baseUri : 'https://'.$baseUri, '/');
        $this->httpClient = $httpClient ?? Psr18ClientDiscovery::find();
        $this->requestFactory = $requestFactory ?? Psr17FactoryDiscovery::findRequestFactory();
        $this->streamFactory = $streamFactory ?? Psr17FactoryDiscovery::findStreamFactory();
        $this->streamHandler = $streamHandler ?? $this->defaultStreamHandler();
    }

    /**
     * A copy that adds these headers to every request, sharing the HTTP client.
     *
     * @param array<string, string> $headers
     */
    public function withHeaders(array $headers): self
    {
        $clone = clone $this;
        $clone->headers = array_merge($this->headers, $headers);

        return $clone;
    }

    public function responses(): ResponsesResource
    {
        return new ResponsesResource($this);
    }

    /**
     * @param array<string, mixed> $payload
     * @param array<string, string> $headers
     *
     * @throws JsonException
     */
    public function jsonRequest(string $method, string $path, array $payload, array $headers = []): RequestInterface
    {
        $request = $this->request($method, $path, $headers)
            ->withHeader('Content-Type', 'application/json')
            ->withBody($this->streamFactory->createStream(json_encode(
                $payload,
                JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION
            )));

        return $request;
    }

    /**
     * @param array<string, string> $headers
     */
    public function request(string $method, string $path, array $headers = []): RequestInterface
    {
        $uri = $this->baseUri.'/'.ltrim($path, '/');
        if ($this->query !== []) {
            $uri .= (str_contains($uri, '?') ? '&' : '?').http_build_query($this->query);
        }

        $request = $this->requestFactory->createRequest($method, $uri);

        if ($this->apiKey !== null) {
            $request = $request->withHeader('Authorization', 'Bearer '.$this->apiKey);
        }

        foreach (array_merge($this->headers, $headers) as $name => $value) {
            $request = $request->withHeader($name, $value);
        }

        return $request;
    }

    /**
     * @throws ApiException
     */
    public function send(RequestInterface $request): ResponseInterface
    {
        return $this->guard($this->httpClient->sendRequest($request));
    }

    /**
     * @throws ApiException
     */
    public function stream(RequestInterface $request): ResponseInterface
    {
        return $this->guard(($this->streamHandler)($request));
    }

    private function guard(ResponseInterface $response): ResponseInterface
    {
        if ($response->getStatusCode() >= 400) {
            throw ApiException::fromResponse($response);
        }

        return $response;
    }

    /**
     * @return Closure(RequestInterface): ResponseInterface
     */
    private function defaultStreamHandler(): Closure
    {
        $client = $this->httpClient;

        if ($client instanceof GuzzleClientInterface) {
            return static fn (RequestInterface $request): ResponseInterface => $client->send($request, ['stream' => true, 'http_errors' => false]);
        }

        return fn (RequestInterface $request): ResponseInterface => $client->sendRequest($request);
    }
}
