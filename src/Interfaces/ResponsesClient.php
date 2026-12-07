<?php

namespace Swis\Agents\Interfaces;

use Swis\Agents\Client\Responses\Events\Event;
use Swis\Agents\Client\Responses\Response;

interface ResponsesClient
{
    /**
     * @param array<string, mixed> $payload
     */
    public function create(array $payload): Response;

    /**
     * @param array<string, mixed> $payload
     * @return iterable<int, Event>
     */
    public function createStreamed(array $payload): iterable;
}
