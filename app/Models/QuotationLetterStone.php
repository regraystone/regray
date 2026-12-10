<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A stone card on a quotation letter: its name, origin and size as the letter
 * says them, and the stone its photo comes from (none when `stone_id` is
 * null).
 *
 * @property int $id
 * @property int $quotation_letter_id
 * @property int $position
 * @property int|null $stone_id
 * @property string $name
 * @property string|null $origin
 * @property string|null $size
 */
#[Fillable(['quotation_letter_id', 'position', 'stone_id', 'name', 'origin', 'size'])]
class QuotationLetterStone extends Model
{
    public $timestamps = false;

    /** @return BelongsTo<Stone, $this> */
    public function stone(): BelongsTo
    {
        return $this->belongsTo(Stone::class);
    }
}
