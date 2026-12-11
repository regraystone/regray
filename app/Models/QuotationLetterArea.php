<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One project on a quotation letter: its inspiration photo beside its stone
 * cards, then its price table, "STONE SUPPLY AND FABRICATION COST (KITCHEN
 * AREA)", with its items and its own subtotal; a row of the cost summary.
 *
 * @property int $id
 * @property int $quotation_letter_id
 * @property int|null $inquiry_project_id The project it was drafted from; null for one added by hand, or once the project is removed.
 * @property int $position
 * @property string $name
 * @property int|null $photo_file_id One of the inquiry's image attachments, as the inspiration photo.
 * @property string|null $photo_path A photo uploaded in the editor instead, on config('quotation-letters.disk').
 */
#[Fillable(['quotation_letter_id', 'inquiry_project_id', 'position', 'name', 'photo_file_id', 'photo_path'])]
class QuotationLetterArea extends Model
{
    public $timestamps = false;

    /** @return HasMany<QuotationLetterItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(QuotationLetterItem::class)->orderBy('position');
    }

    /** @return HasMany<QuotationLetterStone, $this> */
    public function stones(): HasMany
    {
        return $this->hasMany(QuotationLetterStone::class)->orderBy('position');
    }

    /** @return BelongsTo<InquiryProject, $this> */
    public function project(): BelongsTo
    {
        return $this->belongsTo(InquiryProject::class, 'inquiry_project_id');
    }
}
