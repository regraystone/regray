<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A fee in a quotation letter's cost summary, under the projects: "Delivery
 * Fee (Iloilo City – Dropoff Area only)", "Crating Fee", "Mobilization and
 * Lodging Fee". It has an amount, added to the total, or a word printed
 * instead (FREE, Client Expense), which adds nothing.
 *
 * @property int $id
 * @property int $quotation_letter_id
 * @property int $position
 * @property string $label
 * @property string|null $note In red after the label, in brackets.
 * @property string|null $amount A decimal string; null with a word, or until given.
 * @property string|null $text
 */
#[Fillable(['quotation_letter_id', 'position', 'label', 'note', 'amount', 'text'])]
class QuotationLetterFee extends Model
{
    public $timestamps = false;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['amount' => 'decimal:2'];
    }
}
