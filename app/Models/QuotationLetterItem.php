<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A line of a quotation letter's price table. Its total is the discounted
 * price, or else the unit price, times the quantity (QuotationLetterTotals);
 * none while it has no price.
 *
 * @property int $id
 * @property int $quotation_letter_area_id
 * @property int $position
 * @property string $kind stone, installation or other
 * @property string $description
 * @property string|null $remarks
 * @property string|null $unit_price A decimal string.
 * @property string|null $discounted_price
 * @property string $quantity
 * @property string $unit
 */
#[Fillable(['quotation_letter_area_id', 'position', 'kind', 'description', 'remarks', 'unit_price', 'discounted_price', 'quantity', 'unit'])]
class QuotationLetterItem extends Model
{
    public const KINDS = ['stone', 'installation', 'other'];

    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'unit_price' => 'decimal:2',
            'discounted_price' => 'decimal:2',
            'quantity' => 'decimal:2',
        ];
    }
}
