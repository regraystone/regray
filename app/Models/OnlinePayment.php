<?php

namespace App\Models;

use App\Enums\OnlinePaymentMethod;
use App\Enums\OnlinePaymentStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * One attempt by a client to pay online through PayMongo's hosted checkout
 * (OnlinePaymentService). Amounts are whole centavos.
 *
 * @property int $id
 * @property int $inquiry_id
 * @property int|null $back_job_id Set when it pays one of the inquiry's back jobs.
 * @property int|null $payment_request_id Null when the client pays toward the balance.
 * @property int|null $paid_by The client who started it.
 * @property OnlinePaymentMethod $method
 * @property int $amount_centavos What counts toward the contract.
 * @property int $fee_centavos The convenience fee on top.
 * @property int $total_centavos What PayMongo charges: amount plus fee.
 * @property string $idempotency_key
 * @property string|null $checkout_session_id
 * @property string|null $payment_intent_id
 * @property string|null $checkout_url
 * @property string|null $payment_id PayMongo's payment, once paid.
 * @property OnlinePaymentStatus $status
 * @property string|null $card_brand
 * @property string|null $card_last4
 * @property int|null $paymongo_fee_centavos What PayMongo keeps.
 * @property int|null $net_centavos What PayMongo pays out.
 * @property int|null $payment_transaction_id Its row in the inquiry's ledger, once paid.
 * @property int|null $back_job_payment_id Its row in the back job's payments instead, once paid.
 * @property string|null $receipt_number Its acknowledgement receipt, once paid: AR-000001.
 * @property string|null $failure_reason
 * @property Carbon $expires_at
 * @property Carbon|null $paid_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['inquiry_id', 'back_job_id', 'payment_request_id', 'paid_by', 'method', 'amount_centavos', 'fee_centavos', 'total_centavos', 'idempotency_key', 'checkout_session_id', 'payment_intent_id', 'checkout_url', 'payment_id', 'status', 'card_brand', 'card_last4', 'paymongo_fee_centavos', 'net_centavos', 'payment_transaction_id', 'back_job_payment_id', 'receipt_number', 'failure_reason', 'expires_at', 'paid_at'])]
class OnlinePayment extends Model
{
    protected $hidden = ['checkout_url', 'idempotency_key'];

    protected function casts(): array
    {
        return [
            'method' => OnlinePaymentMethod::class,
            'status' => OnlinePaymentStatus::class,
            'amount_centavos' => 'integer',
            'fee_centavos' => 'integer',
            'total_centavos' => 'integer',
            'paymongo_fee_centavos' => 'integer',
            'net_centavos' => 'integer',
            'expires_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function isPending(): bool
    {
        return $this->status === OnlinePaymentStatus::Pending;
    }

    public function isPaid(): bool
    {
        return $this->status === OnlinePaymentStatus::Paid;
    }

    /** How it was paid, as a receipt says it: "GCash", "Visa ending 4242", "Card". */
    public function methodDescription(): string
    {
        if ($this->method === OnlinePaymentMethod::Card && $this->card_last4 !== null) {
            return trim(ucfirst((string) $this->card_brand).' ending '.$this->card_last4);
        }

        return $this->method->shortLabel();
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

    /** @return BelongsTo<PaymentRequest, $this> */
    public function paymentRequest(): BelongsTo
    {
        return $this->belongsTo(PaymentRequest::class);
    }

    /** @return BelongsTo<User, $this> */
    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'paid_by');
    }

    /** @return BelongsTo<BackJobPayment, $this> */
    public function backJobPayment(): BelongsTo
    {
        return $this->belongsTo(BackJobPayment::class);
    }

    /** @return BelongsTo<PaymentTransaction, $this> */
    public function paymentTransaction(): BelongsTo
    {
        return $this->belongsTo(PaymentTransaction::class);
    }
}
