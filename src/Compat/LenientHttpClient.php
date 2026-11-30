<?php

namespace Swis\Agents\Compat;

use Closure;
use GuzzleHttp\ClientInterface as GuzzleClientInterface;
use Http\Discovery\Psr17FactoryDiscovery;
use Http\Discovery\Psr18ClientDiscovery;
use OpenAI\Factory;
use Psr\Http\Client\ClientInterface;
use Psr\Http\Message\RequestInterface;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamFactoryInterface;

/**
 * PSR-18 decorator that normalizes Responses API payloads from OpenAI-compatible
 * gateways before openai-php parses them. Use applyTo() on an OpenAI factory.
 */
final class LenientHttpClient implements ClientInterface
{
    private readonly ClientInterface $inner;

    private readonly StreamFactoryInterface $streamFactory;

    public function __construct(?ClientInterface $inner = null, ?StreamFactoryInterface $streamFactory = null)
    {
        $this->inner = $inner ?? Psr18ClientDiscovery::find();
        $this->streamFactory = $streamFactory ?? Psr17FactoryDiscovery::findStreamFactory();
    }

    public function applyTo(Factory $factory): Factory
    {
        return $factory
            ->withHttpClient($this)
            ->withStreamHandler($this->streamHandler());
    }

    public function sendRequest(RequestInterface $request): ResponseInterface
    {
        return $this->normalize($request, $this->inner->sendRequest($request));
    }

    /**
     * @return Closure(RequestInterface): ResponseInterface
     */
    public function streamHandler(): Closure
    {
        $inner = $this->inner;

        if ($inner instanceof GuzzleClientInterface) {
            return fn (RequestInterface $request): ResponseInterface => $this->normalize(
                $request,
                $inner->send($request, ['stream' => true])
            );
        }

        return fn (RequestInterface $request): ResponseInterface => $this->sendRequest($request);
    }

    private function normalize(RequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        if (! str_contains($request->getUri()->getPath(), '/responses')) {
            return $response;
        }

        $contentType = strtolower($response->getHeaderLine('Content-Type'));

        if (str_contains($contentType, 'text/event-stream')) {
            return $response->withBody(new NormalizingEventStream($response->getBody()));
        }

        if (! str_contains($contentType, 'json')) {
            return $response;
        }

        $body = (string) $response->getBody();
        $decoded = json_decode($body, true);

        if (! is_array($decoded) || isset($decoded['error']) || ! array_key_exists('output', $decoded)) {
            return $response->withBody($this->streamFactory->createStream($body));
        }

        $encoded = json_encode(
            ResponsesPayloadNormalizer::response($decoded),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION
        );

        return $response->withBody($this->streamFactory->createStream($encoded === false ? $body : $encoded));
    }
}
