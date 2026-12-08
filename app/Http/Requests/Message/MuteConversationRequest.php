<?php

namespace App\Http\Requests\Message;

use Illuminate\Foundation\Http\FormRequest;

/** Mutes the thread for the reader, or turns it back on. */
class MuteConversationRequest extends FormRequest
{
    /** The route middleware decides access before this request is resolved. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return ['muted' => ['required', 'boolean']];
    }

    public function muted(): bool
    {
        return $this->boolean('muted');
    }
}
