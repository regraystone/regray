<?php

namespace Tests\Feature\Assistant;

use App\Services\Assistant\AssistantModel;
use App\Services\Assistant\ModelTurn;
use Generator;
use RuntimeException;

/**
 * A scripted stand-in for Claude: each call plays the next turn given to it,
 * a piece of text and, optionally, lookups to make, and remembers what it
 * was sent.
 */
class FakeAssistantModel implements AssistantModel
{
    /** @var list<array{system: array, messages: array, tools: array, effort: string}> */
    public array $calls = [];

    /**
     * @param  list<array{text?: string, tools?: list<array{0: string, 1: array<string, mixed>}>, throw?: bool, stop?: string}>  $turns
     */
    public function __construct(private array $turns = [], public bool $configured = true) {}

    public function isConfigured(): bool
    {
        return $this->configured;
    }

    public function name(): string
    {
        return 'fake-model';
    }

    public function stream(array $system, array $messages, array $tools, string $effort): Generator
    {
        $this->calls[] = compact('system', 'messages', 'tools', 'effort');
        $turn = array_shift($this->turns) ?? ['text' => 'Done.'];

        if ($turn['throw'] ?? false) {
            throw new RuntimeException('The model is down.');
        }

        $text = $turn['text'] ?? '';

        foreach (preg_split('/(?<= )/', $text) ?: [] as $piece) {
            if ($piece !== '') {
                yield $piece;
            }
        }

        $calls = [];
        $content = $text === '' ? [] : [['type' => 'text', 'text' => $text]];

        foreach ($turn['tools'] ?? [] as $index => [$name, $input]) {
            $calls[] = ['id' => "toolu_{$index}", 'name' => $name, 'input' => $input];
            $content[] = ['type' => 'tool_use', 'id' => "toolu_{$index}", 'name' => $name, 'input' => $input];
        }

        return new ModelTurn(
            content: $content,
            text: $text,
            toolCalls: $calls,
            stopReason: $turn['stop'] ?? ($calls === [] ? 'end_turn' : 'tool_use'),
            usage: ['input' => 100, 'output' => 20, 'cache_read' => 50, 'cache_write' => 10],
        );
    }

    /** The tool results the model was sent back after its lookups, by tool use id. */
    public function toolResults(int $call): array
    {
        $last = end($this->calls[$call]['messages']);

        return collect($last['content'])->where('type', 'tool_result')->keyBy('toolUseID')->all();
    }
}
