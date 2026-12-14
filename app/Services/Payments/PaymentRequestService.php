<?php

namespace App\Services\Payments;

use App\Enums\OnlinePaymentStatus;
use App\Enums\PaymentRequestStatus;
use App\Events\PaymentRequestChanged;
use App\Events\PaymentRequested;
use App\Models\Inquiry;
use App\Models\OnlinePayment;
use App\Models\PaymentRequest;
use App\Models\User;
use App\Repositories\Contracts\InquiryRepositoryInterface;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Accounting's payment requests: an amount the client is asked to pay online
 * toward an inquiry, posted as a card in its thread.
 *
 * - A request is made while the inquiry is payable (OnlinePaymentRules), for
 *   at least the minimum and no more than is owed once the requests already
 *   open are counted: open requests never ask for more than the balance.
 * - Withdrawing one cancels it and expires a checkout the client may have
 *   open for it. A payment PayMongo still confirms for it is recorded anyway
 *   (OnlinePaymentService), since the money is in.
 * - Whenever a payment lowers the balance, the open requests that now ask for
 *   more than is owed are cancelled (cancelOverBalance()).
 *
 * Each runs in a transaction holding the inquiry's row lock, so two requests
 * or a request and a payment cannot both pass the balance check.
 */
class PaymentRequestService
{
    public const MESSAGE_NOT_PAYABLE = 'Payment requests are for an approved inquiry that accounting has billed and is still collecting.';

    public const MESSAGE_NOT_OPEN = 'This client cannot pay online yet: online payments are off, or not open to them.';

    public function __construct(
        public readonly InquiryRepositoryInterface $inquiries,
        public readonly PaymongoClient $paymongo,
    ) {}

    /**
     * @throws ModelNotFoundException When `$by` does not read the inquiry.
     * @throws ValidationException When the request cannot be made.
     */
    public function request(User $by, string $reference, int $amountCentavos, string $label, ?string $note): PaymentRequest
    {
        return DB::transaction(function () use ($by, $reference, $amountCentavos, $label, $note): PaymentRequest {
            $inquiry = $this->inquiries->findVisibleByReferenceForUpdate($by, $reference)
                ?? throw (new ModelNotFoundException)->setModel(Inquiry::class, [$reference]);

            if (! OnlinePaymentRules::isPayable($inquiry)) {
                throw ValidationException::withMessages(['amount' => self::MESSAGE_NOT_PAYABLE]);
            }

            if (! OnlinePaymentRules::isOpenToClientOf($inquiry)) {
                throw ValidationException::withMessages(['amount' => self::MESSAGE_NOT_OPEN]);
            }

            $minimum = (int) config('payments.min_centavos');
            $available = $this->owedCentavos($inquiry) - $this->openCentavos($inquiry);

            if ($amountCentavos < $minimum) {
                throw ValidationException::withMessages(['amount' => 'Ask for at least '.OnlinePaymentRules::peso($minimum).'.']);
            }

            if ($amountCentavos > $available) {
                throw ValidationException::withMessages(['amount' => $available <= 0
                    ? 'The open requests already ask for the whole balance.'
                    : 'Ask for at most '.OnlinePaymentRules::peso($available).': the balance less the requests still open.']);
            }

            $request = PaymentRequest::query()->create([
                'inquiry_id' => $inquiry->id,
                'requested_by' => $by->id,
                'amount_centavos' => $amountCentavos,
                'label' => trim($label),
                'note' => $note === null || trim($note) === '' ? null : trim($note),
                'status' => PaymentRequestStatus::Open,
            ]);

            event(new PaymentRequested($request));

            return $request;
        });
    }

    /**
     * Withdraw an open request.
     *
     * @throws ValidationException When it is no longer open.
     */
    public function cancel(User $by, PaymentRequest $request): PaymentRequest
    {
        $expired = DB::transaction(function () use ($by, $request): array {
            Inquiry::query()->whereKey($request->inquiry_id)->lockForUpdate()->first();
            $request->refresh();

            if (! $request->isOpen()) {
                throw ValidationException::withMessages(['request' => 'This request is already '.strtolower($request->status->label()).'.']);
            }

            $this->close($request, "Withdrawn by {$by->name}.", $by->id);

            return $this->expirePending($request);
        });

        $this->expireAtPaymongo($expired);

        return $request;
    }

    /**
     * Cancel the open requests on a locked inquiry that ask for more than is
     * now owed, after a payment. Expects the transaction the payment is in;
     * returns the PayMongo checkouts to expire once it has committed
     * (expireAtPaymongo()).
     *
     * @return list<string>
     */
    public function cancelOverBalance(Inquiry $inquiry): array
    {
        $owed = $this->owedCentavos($inquiry);
        $expired = [];

        $requests = PaymentRequest::query()
            ->where('inquiry_id', $inquiry->id)
            ->where('status', PaymentRequestStatus::Open->value)
            ->where('amount_centavos', '>', max($owed, 0))
            ->get();

        foreach ($requests as $request) {
            $this->close($request, $owed <= 0 ? 'The balance has been paid in full.' : 'The balance is now less than this request.', null);
            $expired = [...$expired, ...$this->expirePending($request)];
        }

        return $expired;
    }

    /** What is still owed on the inquiry, in centavos: its total less what has been paid. */
    public function owedCentavos(Inquiry $inquiry): int
    {
        return (OnlinePaymentRules::totalCentavos($inquiry) ?? 0) - $this->inquiries->paidCentavos($inquiry);
    }

    /** What the inquiry's open requests ask for together, in centavos. */
    public function openCentavos(Inquiry $inquiry): int
    {
        return (int) PaymentRequest::query()
            ->where('inquiry_id', $inquiry->id)
            ->where('status', PaymentRequestStatus::Open->value)
            ->sum('amount_centavos');
    }

    private function close(PaymentRequest $request, string $reason, ?int $by): void
    {
        $request->forceFill([
            'status' => PaymentRequestStatus::Cancelled,
            'cancelled_at' => Date::now(),
            'cancelled_by' => $by,
            'cancel_reason' => $reason,
        ])->save();

        event(new PaymentRequestChanged($request));
    }

    /**
     * Mark the request's pending checkouts expired here; returns their
     * PayMongo ids, to expire there once the transaction has committed.
     *
     * @return list<string>
     */
    private function expirePending(PaymentRequest $request): array
    {
        $pending = OnlinePayment::query()
            ->where('payment_request_id', $request->id)
            ->where('status', OnlinePaymentStatus::Pending->value)
            ->get();

        $pending->each(fn (OnlinePayment $payment) => $payment->forceFill(['status' => OnlinePaymentStatus::Expired])->save());

        return array_values(array_filter($pending->map(fn (OnlinePayment $payment): ?string => $payment->checkout_session_id)->all()));
    }

    /**
     * Expire checkouts at PayMongo, outside any transaction. A failure is
     * reported and left to the sweep (payments:sync).
     *
     * @param  list<string>  $checkoutIds
     */
    public function expireAtPaymongo(array $checkoutIds): void
    {
        foreach ($checkoutIds as $checkoutId) {
            try {
                $this->paymongo->expireCheckoutSession($checkoutId);
            } catch (PaymongoException $exception) {
                report($exception);
            }
        }
    }
}
