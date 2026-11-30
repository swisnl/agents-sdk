<?php

namespace Swis\Agents\Response;

use Generator;
use IteratorAggregate;
use Swis\Agents\Client\OpenAIPhp\StreamEventBridge;
use Swis\Agents\Client\Responses\Events\Event;
use Swis\Agents\Client\Responses\Events\OutputItemEvent;
use Swis\Agents\Client\Responses\Events\ReasoningDelta;
use Swis\Agents\Client\Responses\Events\ReasoningDone;
use Swis\Agents\Client\Responses\Events\ResponseEvent;
use Swis\Agents\Client\Responses\Events\TextDelta;
use Swis\Agents\Client\Responses\Output\OutputFunctionCall;
use Swis\Agents\Client\Responses\Output\OutputMessage;
use Swis\Agents\Client\Responses\Output\OutputReasoning;
use Swis\Agents\Interfaces\AgentInterface;
use Swis\Agents\Interfaces\MessageInterface;
use Swis\Agents\Message;
use Swis\Agents\Orchestrator\RunContext;
use Swis\Agents\Transporters\BasesResponsesTransporter;

/**
 * Basic streamed response wrapper for the Responses endpoint.
 *
 * @implements IteratorAggregate<Payload>
 */
class ResponsesStreamedResponseWrapper implements IteratorAggregate
{
    protected bool $isFinished = false;

    /** @var array<Event> */
    protected array $generated = [];

    /** @var array<ReasoningItem> */
    protected array $reasoningItems = [];

    /**
     * The id (msg_*) of the assistant message item being streamed, if any.
     */
    protected ?string $assistantItemId = null;

    /**
     * @param iterable<Event> $response The streamed events from the Responses client.
     * @param AgentInterface $agent The agent handling tool calls.
     */
    public function __construct(
        protected iterable $response,
        protected AgentInterface $agent
    ) {
    }

    /**
     * Reasoning items captured from `response.output_item.done` events.
     *
     * @return array<ReasoningItem>
     */
    public function reasoningItems(): array
    {
        return $this->reasoningItems;
    }

    /**
     * The id (msg_*) of the assistant message item streamed during the response,
     * or null when the response contained no assistant message.
     */
    public function assistantItemId(): ?string
    {
        return $this->assistantItemId;
    }

    /**
     * Determine if the event carries a finished tool call.
     */
    protected function isToolCall(Event $event): bool
    {
        if (! $event instanceof OutputItemEvent) {
            return false;
        }

        // Ensure the tool call and all of its arguments are completely generated before proceeding
        if ($event->item->status !== null && $event->item->status !== 'completed') {
            return false;
        }

        return in_array($event->item->type, $this->applicableToolCallItemTypes(), true);
    }

    /**
     * @return string[]
     */
    protected function applicableToolCallItemTypes(): array
    {
        return BasesResponsesTransporter::TOOL_CALL_ITEM_TYPES;
    }

    /**
     * Capture a Tool call from the output item event.
     */
    protected function captureToolCall(OutputItemEvent $event): ToolCall
    {
        return BasesResponsesTransporter::toolCallFromOutputItem($event->item);
    }

    /**
     * @return Generator<Payload>
     */
    public function getIterator(): Generator
    {
        $events = $this->isFinished ? $this->generated : $this->response;

        $context = $this->agent->orchestrator()->context;
        $bridgeStreamEvents = $context->observerInvoker()->hasStreamEventObservers($context);

        /** @var OutputItemEvent|null $currentItem */
        $currentItem = null;

        /** @var array<ToolCall> $capturedToolCalls */
        $capturedToolCalls = [];
        foreach ($events as $event) {
            $this->generated[] = $event;

            $this->notifyObservers($context, $event, $bridgeStreamEvents);

            if ($event instanceof ResponseEvent && $event->type === 'response.created') {
                $context->withPreviousResponseId($event->response->id);

                continue;
            }

            if ($event instanceof OutputItemEvent) {
                $currentItem = $event;
            }

            if ($event instanceof OutputItemEvent && $event->isDone()) {
                if ($event->item instanceof OutputMessage && $event->item->role === Message::ROLE_ASSISTANT) {
                    $this->assistantItemId = $event->item->id ?? $this->assistantItemId;
                }

                match (true) {
                    $event->item instanceof OutputMessage => $context->addMessage($this->messageFromOutputMessage($event->item), $this->agent),
                    $event->item instanceof OutputReasoning => $context->addMessage($this->messageFromOutputReasoning($event->item), $this->agent),
                    $event->item instanceof OutputFunctionCall => null, // ToolCall messages are added to the context by the ToolExecutor.
                    default => null,
                };
            }

            if ($event instanceof ReasoningDelta && $event->kind === ReasoningDelta::SUMMARY) {
                $context->observerInvoker()->agentOnReasoningInterval($context, $this->agent, new Payload($event->delta, 'assistant'));

                continue;
            }

            if ($event instanceof ReasoningDone && $event->kind === ReasoningDelta::SUMMARY) {
                $context->observerInvoker()->agentOnReasoning($context, $this->agent, new Message('assistant', $event->text));

                continue;
            }

            if ($event instanceof TextDelta) {
                $item = $currentItem?->item;

                yield new Payload(
                    content: $event->delta,
                    role: $item instanceof OutputMessage ? $item->role : null,
                    itemId: $item?->id,
                );

                continue;
            }

            // Start collecting all parallel Tool calls,
            if ($this->isToolCall($event)) {
                assert($event instanceof OutputItemEvent);
                $capturedToolCalls[] = $this->captureToolCall($event);
            }

            // and execute them when done collecting
            if (! empty($capturedToolCalls) && $event->type === 'response.completed') {
                $this->agent->executeTools($capturedToolCalls);

                break;
            }
        }

        $this->isFinished = true;
    }

    protected function notifyObservers(RunContext $context, Event $event, bool $bridgeStreamEvents): void
    {
        $context->observerInvoker()->agentOnResponseEvent($context, $this->agent, $event);

        if (! $bridgeStreamEvents) {
            return;
        }

        $streamEvent = StreamEventBridge::toOpenAIPhp($event, $context->responsesClient());
        if ($streamEvent !== null) {
            $context->observerInvoker()->agentOnStreamEvent($context, $this->agent, $streamEvent->event, $streamEvent);
        }
    }

    protected function messageFromOutputMessage(OutputMessage $item): MessageInterface
    {
        $content = $item->content[0] ?? null;

        return new Message(
            role: $item->role,
            content: $content === null || $content->type === 'refusal' ? null : $content->text,
            itemId: $item->id,
        );
    }

    protected function messageFromOutputReasoning(OutputReasoning $item): MessageInterface
    {
        return new ReasoningItem(
            id: (string) $item->id,
            encryptedContent: $item->encryptedContent,
            summary: BasesResponsesTransporter::reasoningSummaryFromOutputItem($item),
        );
    }
}
