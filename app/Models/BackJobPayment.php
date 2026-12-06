<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A payment accounting received for an out-of-scope back job. Kept apart from
 * `payment_transactions`, so the inquiry's figures and the sales reports never
 * count it.
 *
 * @property int $id
 * @property int $back_job_id
 * @property string $amount
 * @property int|null $recorded_by
 * @property Carbon $received_at
 * @property Carbon $created_at
 */
#[Fillable(['back_job_id', 'amount', 'recorded_by', 'received_at', 'created_at'])]
class BackJobPayment extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'received_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<BackJob, $this> */
    public function backJob(): BelongsTo
    {
        return $this->belongsTo(BackJob::class);
    }
}
