<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * A name on a quotation letter's By: line.
 *
 * @property int $id
 * @property int $quotation_letter_id
 * @property int $position
 * @property string $name
 */
#[Fillable(['quotation_letter_id', 'position', 'name'])]
class QuotationLetterPreparer extends Model
{
    public $timestamps = false;
}
