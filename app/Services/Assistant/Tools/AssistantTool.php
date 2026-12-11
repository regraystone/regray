<?php

namespace App\Services\Assistant\Tools;

use App\Models\AssistantConversation;
use App\Models\User;

/**
 * One lookup the AI Assistant may make. Every lookup runs as the person who
 * asked and reads only what they may already read in Regray (the same
 * visibleTo() scopes as the pages), so nothing outside it ever reaches the
 * model.
 */
interface AssistantTool
{
    /** The tool's name, as the model calls it. */
    public function name(): string;

    /**
     * The definition sent to the model: description and input schema.
     *
     * @return array{name: string, description: string, inputSchema: array{type: 'object', properties: array<string, array<string, mixed>>, required: list<string>, additionalProperties: false}, strict: bool, eagerInputStreaming: bool}
     */
    public function definition(): array;

    /** Whether `$user` may make this lookup at all. */
    public function availableTo(User $user): bool;

    /**
     * What the chip above the reply says while it runs: "Read the schedule
     * for Dec 7 – Dec 13".
     *
     * @param  array<string, mixed>  $input
     */
    public function label(array $input): string;

    /**
     * @param  array<string, mixed>  $input
     *
     * @throws ToolInputException when the input does not make sense
     */
    public function run(User $user, array $input, ?AssistantConversation $conversation = null): ToolResult;
}
