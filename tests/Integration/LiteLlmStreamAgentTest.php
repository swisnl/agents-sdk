<?php

namespace Swis\Agents\Tests\Integration;

use GuzzleHttp\Psr7\Response;
use Http\Mock\Client as MockClient;
use OpenAI;
use PHPUnit\Framework\TestCase;
use Swis\Agents\Agent;
use Swis\Agents\AgentObserver;
use Swis\Agents\Compat\LenientHttpClient;
use Swis\Agents\Interfaces\AgentInterface;
use Swis\Agents\Interfaces\MessageInterface;
use Swis\Agents\Orchestrator;
use Swis\Agents\Orchestrator\RunContext;
use Swis\Agents\Response\Payload;
use Swis\Agents\Tests\Concerns\RequiresOpenAIPhp;

class LiteLlmStreamAgentTest extends TestCase
{
    use RequiresOpenAIPhp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->requireOpenAIPhp('>=0.20');
    }

    public function testAgentStreamsALiteLlmResponse(): void
    {
        $http = new MockClient();
        $http->addResponse(new Response(
            200,
            ['Content-Type' => 'text/event-stream'],
            (string) file_get_contents(__DIR__.'/../Fixtures/LiteLlm/responses-stream.sse')
        ));

        $client = (new LenientHttpClient($http))
            ->applyTo(OpenAI::factory()->withApiKey('test')->withBaseUri('litellm.test/v1'))
            ->make();

        $observer = new class () extends AgentObserver {
            /** @var array<string> */
            public array $reasoning = [];

            public function onReasoning(AgentInterface $agent, MessageInterface $message, RunContext $context): void
            {
                $this->reasoning[] = (string) $message->content();
            }
        };

        $orchestrator = (new Orchestrator('LiteLLM'))
            ->withClient($client)
            ->withAgentObserver($observer)
            ->disableTracing();

        $tokens = [];
        $response = $orchestrator->runStreamed(new Agent('Qwen'), function (Payload $token) use (&$tokens) {
            if (isset($token->content)) {
                $tokens[] = $token->content;
            }
        });

        $this->assertSame(['Hallo! ', 'Waarmee kan ik ', 'je helpen?'], $tokens);
        $this->assertSame('Hallo! Waarmee kan ik je helpen?', $response->content());
        $this->assertSame(['Even nadenken.'], $observer->reasoning);
        $this->assertSame('resp_litellm_1', $orchestrator->context->previousResponseId());
    }
}
