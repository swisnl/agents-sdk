<?php

namespace Swis\Agents\Client\Exceptions;

use RuntimeException;

final class StreamStalledException extends RuntimeException
{
    public function __construct(public readonly float $silenceSeconds)
    {
        parent::__construct(sprintf('The stream sent nothing for %.1f seconds', $silenceSeconds));
    }
}
