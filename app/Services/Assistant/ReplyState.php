<?php

namespace App\Services\Assistant;

/** A reply as far as it has got, while AssistantChatService streams it. */
final class ReplyState
{
    public string $text = '';

    /** @var list<array{label: string}> */
    public array $tools = [];

    /** @var list<array<string, mixed>> */
    public array $sources = [];

    public ?string $stopReason = null;

    /** @var array{input: int, output: int, cache_read: int, cache_write: int} */
    public array $usage = ['input' => 0, 'output' => 0, 'cache_read' => 0, 'cache_write' => 0];

    /** Saved as complete or failed; anything else when the stream ends is a stop. */
    public bool $finished = false;

    /** @param array{input: int, output: int, cache_read: int, cache_write: int} $usage */
    public function add(array $usage): void
    {
        foreach ($this->usage as $key => $value) {
            $this->usage[$key] = $value + ($usage[$key] ?? 0);
        }
    }

    /** @param array<string, mixed> $source */
    public function addSource(array $source): void
    {
        foreach ($this->sources as $known) {
            if ($known['kind'] === $source['kind'] && $known['title'] === $source['title']) {
                return;
            }
        }

        $this->sources[] = $source;
    }
}
