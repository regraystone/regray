<?php

namespace App\Http\Requests\Saved;

use App\Models\SavedFolder;

/**
 * A folder's name, when it is made or renamed. Made from the "Save to" sheet,
 * it may also name the piece it is for, which goes straight in.
 */
class SavedFolderRequest extends SavedFolderPieceRequest
{
    protected function prepareForValidation(): void
    {
        if (is_string($this->input('name'))) {
            $this->merge(['name' => preg_replace('/\s+/u', ' ', trim($this->input('name')))]);
        }
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        return [
            ...parent::rules(),
            'name' => ['required', 'string', 'max:'.SavedFolder::NAME_MAX],
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return [
            'name.required' => 'Give the folder a name.',
            'name.max' => 'Keep the name to '.SavedFolder::NAME_MAX.' characters.',
        ];
    }

    public function name(): string
    {
        return (string) $this->validated('name');
    }
}
