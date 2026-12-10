<?php

/*
 * The AI Assistant: a chat with Claude for business analysis. What it may
 * read and how it behaves is the admin's (AI Settings, the
 * `assistant_settings` row); this file holds what only a deploy changes.
 */

return [
    // Without a key the chat says it is not set up yet and sends nothing.
    'api_key' => env('ANTHROPIC_API_KEY'),

    'model' => env('ASSISTANT_MODEL', 'claude-opus-5-5'),

    // The longest one reply may run, thinking included.
    'max_tokens' => (int) env('ASSISTANT_MAX_TOKENS', 16000),

    // How many rounds of lookups one reply may make before it must answer.
    'max_tool_rounds' => (int) env('ASSISTANT_MAX_TOOL_ROUNDS', 6),

    // Seconds to wait for the next piece of a reply before giving up on it.
    'read_timeout' => (int) env('ASSISTANT_READ_TIMEOUT', 120),

    // The earlier messages of a chat sent with each new one, newest kept.
    'history_messages' => (int) env('ASSISTANT_HISTORY_MESSAGES', 20),

    // US dollars per million tokens, for the estimate on AI Settings.
    'prices' => [
        'input' => 4.0,
        'output' => 20.0,
        'cache_read' => 0.2,
        'cache_write' => 5.0,
    ],
];
