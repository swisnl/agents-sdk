<?php

namespace Swis\Agents\Client\Exceptions;

use Psr\Http\Message\ResponseInterface;
use RuntimeException;
use Swis\Agents\Client\Support\Data;

final class ApiException extends RuntimeException
{
    public function __construct(
        string $message,
        public readonly int $statusCode,
        public readonly ?string $errorType,
        public readonly ?string $errorCode,
        public readonly string $body,
    ) {
        parent::__construct($message, $statusCode);
    }

    public static function fromResponse(ResponseInterface $response): self
    {
        $body = (string) $response->getBody();
        $decoded = json_decode($body, true);
        $error = is_array($decoded) ? (Data::nullableArray($decoded, 'error') ?? $decoded) : [];

        $message = Data::nullableString($error, 'message')
            ?? (is_array($decoded) ? Data::nullableString($decoded, 'detail') : null)
            ?? ($body !== '' ? mb_substr($body, 0, 500) : $response->getReasonPhrase());

        return new self(
            sprintf('HTTP %d: %s', $response->getStatusCode(), $message),
            $response->getStatusCode(),
            Data::nullableString($error, 'type'),
            Data::nullableString($error, 'code'),
            $body,
        );
    }
}
