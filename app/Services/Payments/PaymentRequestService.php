<?php

namespace App\Services\Payments;

use App\Enums\OnlinePaymentStatus;
use App\Enums\PaymentRequestStatus;
use App\Events\PaymentRequestChanged;
use App\Events\PaymentRequested;
use App\Models\BackJobPayment;
use App\Models\OnlinePayment;
use App\Models\PaymentRequest;
use App\Models\User;
use App\Repositories\Contracts\InquiryRepositoryInterface;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Accounting's payment requests: an amount the client is asked to pay online
 * toward an inquiry or one of its out-of-scope back jobs (a Payable), posted
 * as a card in the inquiry's thread.
 *
 * - A request is made while it is payable (Payable::isPayable()) and the
 *   client can pay online, for at least the minimum and no more than is owed
 *   once the requests already open are counted: open requests never ask for
 *   more than the balance. An inquiry and each of its back jobs keep their
 *   own balance.
 * - Withdrawing one cancels it and expires a checkout the client may have
 *   open for it. A payment PayMongo still confirms for it is recorded anyway
 *   (OnlinePaymentService), since the money is in.
 * - Whenever a payment lowers the balance, the open requests that now ask for
 *   more than is owed are cancelled (cancelOverBalance()).
 *
 * Each runs in a transaction holding the inquiry's or the back job's row
 * lock (Payable::lockForUpdate()), so two requests or a request and a
 * payment cannot both pass the balance check.
 */
class PaymentRequestService
{
    public const MESSAGE_NOT_PAYABLE = 'Payment requests are for an approved quotation that accounting has billed and is still collecting.';

    public const MESSAGE_NOT_OPEN = 'This client cannot pay online yet: online payments are off, or not open to them.';

    public function __construct(
        public readonly InquiryRepositoryInterface $inquiries,
        public readonly PaymongoClient $paymongo,
    ) {}

    /**
     * Expects `$by` allowed to ask (InquiryPolicy::requestPayment(), or
     * BackJobPolicy::updateStatus() on payment); checks the rest under the lock.
     *
     * @throws ValidationException When the request cannot be made.
     */
    public function request(User $by, Payable $payable, int $amountCentavos, string $label, ?string $note): PaymentRequest
    {
        return DB::transaction(function () use ($by, $payable, $amountCentavos, $label, $note): PaymentRequest {
            $payable = $payable->lockForUpdate();

            if (! $payable->isPayable()) {
                throw ValidationException::withMessages(['amount' => self::MESSAGE_NOT_PAYABLE]);
            }

            if (! OnlinePaymentRules::isOpenToClientOf($payable->inquiry)) {
                throw ValidationException::withMessages(['amount' => self::MESSAGE_NOT_OPEN]);
            }

            $minimum = (int) config('payments.min_centavos');
            $available = $this->owedCentavos($payable) - $this->openCentavos($payable);

            if ($amountCentavos < $minimum) {
                throw ValidationException::withMessages(['amount' => 'Ask for at least '.OnlinePaymentRules::peso($minimum).'.']);
            }

            if ($amountCentavos > $available) {
                throw ValidationException::withMessages(['amount' => $available <= 0
                    ? 'The open requests already ask for the whole balance.'
                    : 'Ask for at most '.OnlinePaymentRules::peso($available).': the balance less the requests still open.']);
            }

            $request = PaymentRequest::query()->create([
                ...$payable->keys(),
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
            Payable::forRequest($request)->lockForUpdate();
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
     * Cancel the open requests on a locked payable that ask for more than is
     * now owed, after a payment. Expects the transaction the payment is in;
     * returns the PayMongo checkouts to expire once it has committed
     * (expireAtPaymongo()).
     *
     * @return list<string>
     */
    public function cancelOverBalance(Payable $payable): array
    {
        $owed = $this->owedCentavos($payable);
        $expired = [];

        $requests = $payable->scope(PaymentRequest::query())
            ->where('status', PaymentRequestStatus::Open->value)
            ->where('amount_centavos', '>', max($owed, 0))
            ->get();

        foreach ($requests as $request) {
            $this->close($request, $owed <= 0 ? 'The balance has been paid in full.' : 'The balance is now less than this request.', null);
            $expired = [...$expired, ...$this->expirePending($request)];
        }

        return $expired;
    }

    /** What is still owed, in centavos: the total less what has been paid. */
    public function owedCentavos(Payable $payable): int
    {
        return ($payable->totalCentavos() ?? 0) - $this->paidCentavos($payable);
    }

    /**
     * What has been paid, in centavos: on an inquiry, net of refunds; on a
     * back job, every payment in `back_job_payments`.
     */
    public function paidCentavos(Payable $payable): int
    {
        return $payable->backJob === null
            ? $this->inquiries->paidCentavos($payable->inquiry)
            : (int) round((float) BackJobPayment::query()->where('back_job_id', $payable->backJob->id)->sum('amount') * 100);
    }

    /** What its open requests ask for together, in centavos. */
    public function openCentavos(Payable $payable): int
    {
        return (int) $payable->scope(PaymentRequest::query())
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
