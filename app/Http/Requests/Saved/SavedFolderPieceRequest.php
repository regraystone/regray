<?php

namespace App\Http\Requests\Saved;

use Illuminate\Foundation\Http\FormRequest;

/**
 * A saved piece as the hearts name it: its kind and slug. Optional where the
 * route lists folders or makes one (whether, and which, piece it is for);
 * required where a piece goes in or out of a folder.
 */
class SavedFolderPieceRequest extends FormRequest
{
    /** The kinds a folder holds. */
    public const KINDS = ['stone', 'furniture'];

    /** The route middleware decides access; the service, whose folder it is. */
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, array<int, string>> */
    public function rules(): array
    {
        $required = $this->piecesRequired() ? 'required' : 'nullable';

        return [
            'kind' => [$required, 'required_with:slug', 'string', 'in:'.implode(',', self::KINDS)],
            'slug' => [$required, 'required_with:kind', 'string', 'max:100', 'regex:/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/'],
        ];
    }

    public function kind(): ?string
    {
        $kind = $this->validated('kind');

        return is_string($kind) ? $kind : null;
    }

    public function slug(): ?string
    {
        $slug = $this->validated('slug');

        return is_string($slug) ? $slug : null;
    }

    /** Putting a piece in or taking it out needs one; listing and making a folder do not. */
    protected function piecesRequired(): bool
    {
        return $this->routeIs('saved.folders.pieces.*');
    }
}
