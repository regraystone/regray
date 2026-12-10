<?php

namespace App\Services\Assistant;

use Generator;

/**
 * The model behind the AI Assistant. ClaudeAssistantModel calls Claude; the
 * tests bind a fake.
 */
interface AssistantModel
{
    /** Whether it can be called at all (an API key is set). */
    public function isConfigured(): bool;

    /**
     * One turn: yields each piece of text as it arrives, and returns the
     * finished turn.
     *
     * `$messages` holds plain text, the content of the model's earlier turns
     * as it gave them (ModelTurn::$content), and tool results as
     * `['type' => 'tool_result', 'toolUseID' => ..., 'content' => ..., 'isError' => ...]`.
     *
     * @param  list<array{type: 'text', text: string, cacheControl?: array{type: 'ephemeral'}}>  $system
     * @param  list<array{role: string, content: string|list<mixed>}>  $messages
     * @param  list<array{name: string, description: string, inputSchema: array{type: 'object', properties: array<string, array<string, mixed>>, required: list<string>, additionalProperties: false}, strict: bool, eagerInputStreaming: bool}>  $tools
     * @return Generator<int, string, mixed, ModelTurn>
     */
    public function stream(array $system, array $messages, array $tools, string $effort): Generator;

    /** The model's id, kept on each reply. */
    public function name(): string;
}
