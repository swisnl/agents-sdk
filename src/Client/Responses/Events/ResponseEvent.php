<?php

namespace Swis\Agents\Client\Responses\Events;

use Swis\Agents\Client\Responses\Response;
use Swis\Agents\Client\Support\Data;

final readonly class ResponseEvent extends Event
{
    public const TYPES = [
        'response.created',
        'response.queued',
        'response.in_progress',
        'response.completed',
        'response.failed',
        'response.incomplete',
    ];

    /**
     * @param array<array-key, mixed> $raw
     */
    public function __construct(string $type, int $sequenceNumber, public Response $response, array $raw)
    {
        parent::__construct($type, $sequenceNumber, $raw);
    }

    /**
     * @param array<array-key, mixed> $data
     */
    public static function fromData(string $type, array $data): self
    {
        return new self($type, Data::int($data, 'sequence_number'), Response::from(Data::array($data, 'response')), $data);
    }
}
