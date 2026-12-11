<?php

namespace App\Models;

use Database\Factories\SavedFolderFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Support\Carbon;

/**
 * A client's folder of saved pieces, as Pinterest has boards
 * (SavedFolderService). It holds only pieces its owner has saved.
 *
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['name'])]
class SavedFolder extends Model
{
    /** @use HasFactory<SavedFolderFactory> */
    use HasFactory;

    /** How many folders one client may have. */
    public const MAX_PER_USER = 50;

    /** The longest name a folder may have. */
    public const NAME_MAX = 50;

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsToMany<Stone, $this> */
    public function stones(): BelongsToMany
    {
        return $this->belongsToMany(Stone::class, 'saved_folder_stones')
            ->withPivot('created_at');
    }

    /** @return BelongsToMany<Furniture, $this> */
    public function furniture(): BelongsToMany
    {
        return $this->belongsToMany(Furniture::class, 'saved_folder_furniture')
            ->withPivot('created_at');
    }
}
