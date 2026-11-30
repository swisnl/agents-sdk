<?php

namespace Swis\Agents\Client\OpenAIPhp;

use ErrorException;
use OpenAI\Responses\Meta\MetaInformation;
use OpenAI\Responses\Responses\CreateStreamedResponse;
use Swis\Agents\Client\Responses\Events\Event;
use Swis\Agents\Client\Responses\Events\GenericEvent;
use Swis\Agents\Client\Responses\Events\Heartbeat;
use Swis\Agents\Compat\ResponsesPayloadNormalizer;
use Swis\Agents\Interfaces\ResponsesClient;
use Throwable;

/**
 * Turns SDK events back into openai-php DTOs for observers that still implement
 * onStreamEvent. Fails soft: anything openai-php cannot parse is skipped.
 */
final class StreamEventBridge
{
    public static function toOpenAIPhp(Event $event, ?ResponsesClient $client = null): ?CreateStreamedResponse
    {
        if ($event instanceof Heartbeat || $event instanceof GenericEvent) {
            return null;
        }

        if ($client instanceof OpenAIPhpAdapter) {
            return $client->original($event);
        }

        if (! class_exists(CreateStreamedResponse::class)) {
            return null;
        }

        $data = $event->raw;
        $data['type'] = $event->type;
        $data = ResponsesPayloadNormalizer::streamEvent($data);
        $data['__meta'] = MetaInformation::from([]);

        set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
            throw new ErrorException($message, 0, $severity, $file, $line);
        });

        try {
            return CreateStreamedResponse::from($data);
        } catch (Throwable) {
            return null;
        } finally {
            restore_error_handler();
        }
    }
}
