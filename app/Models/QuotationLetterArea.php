<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * One section of a quotation letter's price table, "STONE SUPPLY AND
 * FABRICATION COST (KITCHEN)", with its items and its own subtotal.
 *
 * @property int $id
 * @property int $quotation_letter_id
 * @property int $position
 * @property string $name
 */
#[Fillable(['quotation_letter_id', 'position', 'name'])]
class QuotationLetterArea extends Model
{
    public $timestamps = false;

    /** @return HasMany<QuotationLetterItem, $this> */
    public function items(): HasMany
    {
        return $this->hasMany(QuotationLetterItem::class)->orderBy('position');
    }
}
