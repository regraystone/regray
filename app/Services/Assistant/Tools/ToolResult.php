<?php

namespace App\Services\Assistant\Tools;

/**
 * What a lookup found, as JSON for the model, and where it came from for the
 * Sources under the reply. A source's `href` is set only when the person who
 * asked may open that page.
 */
final readonly class ToolResult
{
    /**
     * @param  array<string, mixed>  $data
     * @param  list<array{kind: string, title: string, href: string|null, reference?: string}>  $sources
     */
    public function __construct(
        public array $data,
        public array $sources = [],
    ) {}

    public function json(): string
    {
        return json_encode($this->data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR);
    }
}
