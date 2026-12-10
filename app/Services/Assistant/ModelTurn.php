<?php

namespace App\Services\Assistant;

/**
 * One finished turn of the model: what to send back as its message
 * (`content`, kept as the model gave it, thinking included), the text it
 * wrote, the lookups it asked for, why it stopped and the tokens it used.
 */
final readonly class ModelTurn
{
    /**
     * @param  list<mixed>  $content
     * @param  list<array{id: string, name: string, input: array<string, mixed>}>  $toolCalls
     * @param  array{input: int, output: int, cache_read: int, cache_write: int}  $usage
     */
    public function __construct(
        public array $content,
        public string $text,
        public array $toolCalls,
        public ?string $stopReason,
        public array $usage,
    ) {}
}
