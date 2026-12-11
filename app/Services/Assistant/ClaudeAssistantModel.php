<?php

namespace App\Services\Assistant;

use Anthropic\Client;
use Anthropic\Lib\Streaming\MessageAccumulator;
use Anthropic\Messages\AssistantMessageParam;
use Anthropic\Messages\OutputConfig;
use Anthropic\Messages\OutputConfig\Effort;
use Anthropic\Messages\RawContentBlockDeltaEvent;
use Anthropic\Messages\RedactedThinkingBlock;
use Anthropic\Messages\RedactedThinkingBlockParam;
use Anthropic\Messages\TextBlock;
use Anthropic\Messages\TextBlockParam;
use Anthropic\Messages\TextDelta;
use Anthropic\Messages\ThinkingBlock;
use Anthropic\Messages\ThinkingBlockParam;
use Anthropic\Messages\Tool;
use Anthropic\Messages\ToolResultBlockParam;
use Anthropic\Messages\ToolUseBlock;
use Anthropic\Messages\ToolUseBlockParam;
use Anthropic\Messages\UserMessageParam;
use App\Models\AssistantMessage;
use Generator;
use GuzzleHttp\Client as GuzzleClient;
use LogicException;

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
            messages: array_map($this->message(...), $messages),
            model: $this->name(),
            cacheControl: ['type' => 'ephemeral'],
            outputConfig: OutputConfig::with(effort: Effort::tryFrom($effort) ?? Effort::MEDIUM),
            system: $system,
            tools: $tools === [] ? null : array_map(fn (array $tool): Tool => Tool::with(
                inputSchema: $tool['inputSchema'],
                name: $tool['name'],
                description: $tool['description'],
                eagerInputStreaming: $tool['eagerInputStreaming'],
                strict: $tool['strict'],
            ), $tools),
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
                    'input' => $block->input,
                ];
            }
        }

        return new ModelTurn(
            content: $message->content,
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

    /**
     * One message of the conversation as the SDK takes it.
     *
     * @param  array{role: string, content: string|list<mixed>}  $message
     */
    private function message(array $message): UserMessageParam|AssistantMessageParam
    {
        $content = is_string($message['content'])
            ? $message['content']
            : array_map($this->block(...), $message['content']);

        return $message['role'] === AssistantMessage::ROLE_ASSISTANT
            ? AssistantMessageParam::with(content: $content)
            : UserMessageParam::with(content: $content);
    }

    /**
     * A block of an earlier turn, sent back as the model gave it (thinking
     * included, with its signature), or a lookup's result.
     */
    private function block(mixed $block): TextBlockParam|ToolUseBlockParam|ThinkingBlockParam|RedactedThinkingBlockParam|ToolResultBlockParam
    {
        if ($block instanceof TextBlock) {
            return TextBlockParam::with(text: $block->text);
        }

        if ($block instanceof ToolUseBlock) {
            return ToolUseBlockParam::with(id: $block->id, input: $block->input, name: $block->name);
        }

        if ($block instanceof ThinkingBlock) {
            return ThinkingBlockParam::with(signature: $block->signature, thinking: $block->thinking);
        }

        if ($block instanceof RedactedThinkingBlock) {
            return RedactedThinkingBlockParam::with(data: $block->data);
        }

        if (is_array($block) && ($block['type'] ?? null) === 'tool_result' && is_string($block['toolUseID'] ?? null) && is_string($block['content'] ?? null)) {
            return ToolResultBlockParam::with(toolUseID: $block['toolUseID'], content: $block['content'], isError: ($block['isError'] ?? false) === true);
        }

        throw new LogicException('The conversation holds a block the assistant does not send back: '.get_debug_type($block).'.');
    }

    private function client(): Client
    {
        return $this->client ??= new Client(apiKey: (string) config('assistant.api_key'));
    }
}
