<?php

namespace App\Http\Requests\BackJob;

use App\Services\BackJobStatusRules;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * A back job's title, concern and photos: when the coordinator logs it, and
 * when they edit it (the photos are added to those it has).
 */
class SaveBackJobRequest extends FormRequest
{
    /** The route middleware and the policies decide access. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        $limits = config('inquiry.limits');

        return [
            'title' => ['required', 'string', 'max:'.BackJobStatusRules::TITLE_MAX_LENGTH],
            'concern' => ['required', 'string', 'max:'.BackJobStatusRules::CONCERN_MAX_LENGTH],
            'photos' => ['nullable', 'array', 'max:'.$limits['files']],
            'photos.*' => ['file', 'mimes:jpg,jpeg,png', 'max:'.$limits['file_kilobytes']],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'title.required' => 'Give the concern a short title.',
            'concern.required' => 'Describe what the client reported.',
            'photos.*.mimes' => 'Photos must be JPG or PNG.',
        ];
    }

    public function title(): string
    {
        return trim((string) $this->validated('title'));
    }

    public function concern(): string
    {
        return trim((string) $this->validated('concern'));
    }

    /** @return list<UploadedFile> */
    public function photos(): array
    {
        return array_values(array_filter((array) $this->file('photos', []), fn ($file): bool => $file instanceof UploadedFile));
    }
}
