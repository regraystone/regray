<?php

namespace App\Http\Requests\Assistant;

use Illuminate\Foundation\Http\FormRequest;

/** A message to the AI Assistant: the text, and the chat it goes in (none for a new chat). */
class SendAssistantMessageRequest extends FormRequest
{
    public const MAX_LENGTH = 4000;

    /** The route middleware decides access; the chat's owner is checked by the controller. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, mixed>> */
    public function rules(): array
    {
        return [
            'text' => ['required', 'string', 'max:'.self::MAX_LENGTH],
            'conversation_id' => ['nullable', 'integer'],
        ];
    }

    public function text(): string
    {
        return trim((string) $this->validated('text'));
    }
}
