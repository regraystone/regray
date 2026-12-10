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
     * @param  list<array<string, mixed>>  $system
     * @param  list<array<string, mixed>>  $messages
     * @param  list<array<string, mixed>>  $tools
     * @return Generator<int, string, mixed, ModelTurn>
     */
    public function stream(array $system, array $messages, array $tools, string $effort): Generator;

    /** The model's id, kept on each reply. */
    public function name(): string;
}
