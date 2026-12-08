<?php

namespace App\Http\Requests\Message;

use Illuminate\Foundation\Http\FormRequest;

/** The next page of a thread's media (photos and videos) or of its files. */
class InfoAttachmentsRequest extends FormRequest
{
    /** The route middleware decides access before this request is resolved. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            'kind' => ['required', 'in:media,files'],
            'before' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function isMedia(): bool
    {
        return $this->validated('kind') === 'media';
    }

    public function beforeId(): ?int
    {
        return $this->filled('before') ? (int) $this->validated('before') : null;
    }
}
