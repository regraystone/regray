<?php

namespace App\Models;

use App\Enums\PaymentRequestStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Carbon;

/**
 * An amount accounting asked the client to pay online toward an inquiry, or
 * toward one of its out-of-scope back jobs, posted as a card in the
 * inquiry's thread (PaymentRequestService).
 *
 * @property int $id
 * @property int $inquiry_id
 * @property int|null $back_job_id Set when it is for one of the inquiry's back jobs.
 * @property int|null $requested_by
 * @property int $amount_centavos
 * @property string $label
 * @property string|null $note
 * @property PaymentRequestStatus $status
 * @property Carbon|null $paid_at
 * @property Carbon|null $cancelled_at
 * @property int|null $cancelled_by
 * @property string|null $cancel_reason
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['inquiry_id', 'back_job_id', 'requested_by', 'amount_centavos', 'label', 'note', 'status', 'paid_at', 'cancelled_at', 'cancelled_by', 'cancel_reason'])]
class PaymentRequest extends Model
{
    protected function casts(): array
    {
        return [
            'status' => PaymentRequestStatus::class,
            'amount_centavos' => 'integer',
            'paid_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function isOpen(): bool
    {
        return $this->status === PaymentRequestStatus::Open;
    }

    /** @return BelongsTo<Inquiry, $this> */
    public function inquiry(): BelongsTo
    {
        return $this->belongsTo(Inquiry::class);
    }

    /** @return BelongsTo<BackJob, $this> */
    public function backJob(): BelongsTo
    {
        return $this->belongsTo(BackJob::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requester(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @return HasMany<OnlinePayment, $this> */
    public function onlinePayments(): HasMany
    {
        return $this->hasMany(OnlinePayment::class);
    }
}
