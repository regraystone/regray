<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A payment received for an out-of-scope back job, recorded by accounting or
 * paid online. Kept apart from `payment_transactions`, so the inquiry's own
 * figures never count it; the Sales page counts it as the back job's
 * (SalesReportRepository).
 *
 * @property int $id
 * @property int $back_job_id
 * @property string $amount
 * @property PaymentMethod|null $method How it was paid; null on rows from before.
 * @property string|null $reference PayMongo's payment, for one paid online.
 * @property int|null $recorded_by
 * @property Carbon $received_at
 * @property Carbon $created_at
 */
#[Fillable(['back_job_id', 'amount', 'method', 'reference', 'recorded_by', 'received_at', 'created_at'])]
class BackJobPayment extends Model
{
    public const UPDATED_AT = null;

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'method' => PaymentMethod::class,
            'received_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<BackJob, $this> */
    public function backJob(): BelongsTo
    {
        return $this->belongsTo(BackJob::class);
    }

    /** @return BelongsTo<User, $this> Accounting, who recorded it; none for one paid online. */
    public function recordedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by');
    }
}
