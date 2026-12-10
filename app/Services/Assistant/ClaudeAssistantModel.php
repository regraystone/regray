<?php

namespace App\Services\Assistant;

use Anthropic\Client;
use Anthropic\Lib\Streaming\MessageAccumulator;
use Anthropic\Messages\RawContentBlockDeltaEvent;
use Anthropic\Messages\TextBlock;
use Anthropic\Messages\TextDelta;
use Anthropic\Messages\ToolUseBlock;
use Generator;
use GuzzleHttp\Client as GuzzleClient;

/**
 * The AI Assistant's model: Claude, through the Anthropic SDK, streamed.
 *
 * The static part of the system prompt carries a cache breakpoint
 * (AssistantPromptBuilder), and automatic caching covers the growing
 * conversation, so a reply's later lookup rounds re-read the earlier ones
 * from the cache.
 */
class ClaudeAssistantModel implements AssistantModel
{
    private ?Client $client = null;

    public function isConfigured(): bool
    {
        return filled(config('assistant.api_key'));
    }

    public function name(): string
    {
        return (string) config('assistant.model');
    }

    public function stream(array $system, array $messages, array $tools, string $effort): Generator
    {
        $stream = $this->client()->messages->createStream(
            maxTokens: config()->integer('assistant.max_tokens'),
            messages: $messages,
            model: $this->name(),
            cacheControl: ['type' => 'ephemeral'],
            outputConfig: ['effort' => $effort],
            system: $system,
            tools: $tools === [] ? null : $tools,
            requestOptions: [
                'streamingTransporter' => new GuzzleClient([
                    'stream' => true,
                    'connect_timeout' => 10,
                    'read_timeout' => config()->integer('assistant.read_timeout'),
                ]),
            ],
        );

        $accumulator = MessageAccumulator::forMessages();

        foreach ($stream as $event) {
            $accumulator->accumulate($event);

            if ($event instanceof RawContentBlockDeltaEvent && $event->delta instanceof TextDelta) {
                yield $event->delta->text;
            }
        }

        $message = $accumulator->message();
        $text = '';
        $toolCalls = [];

        foreach ($message->content as $block) {
            if ($block instanceof TextBlock) {
                $text .= $block->text;
            } elseif ($block instanceof ToolUseBlock) {
                $toolCalls[] = [
                    'id' => $block->id,
                    'name' => $block->name,
                    'input' => is_array($block->input) ? $block->input : [],
                ];
            }
        }

        return new ModelTurn(
            content: array_values($message->content),
            text: $text,
            toolCalls: $toolCalls,
            stopReason: $message->stopReason,
            usage: [
                'input' => (int) $message->usage->inputTokens,
                'output' => (int) $message->usage->outputTokens,
                'cache_read' => (int) ($message->usage->cacheReadInputTokens ?? 0),
                'cache_write' => (int) ($message->usage->cacheCreationInputTokens ?? 0),
            ],
        );
    }

    private function client(): Client
    {
        return $this->client ??= new Client(apiKey: (string) config('assistant.api_key'));
    }
}
