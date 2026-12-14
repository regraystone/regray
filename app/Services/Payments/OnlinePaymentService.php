<?php

namespace App\Services\Payments;

use App\Enums\OnlinePaymentMethod;
use App\Enums\OnlinePaymentStatus;
use App\Enums\PaymentRequestStatus;
use App\Events\OnlinePaymentReceived;
use App\Events\PaymentRequestChanged;
use App\Models\Inquiry;
use App\Models\OnlinePayment;
use App\Models\PaymentRequest;
use App\Models\User;
use App\Repositories\Contracts\InquiryRepositoryInterface;
use App\Services\InquiryStatusUpdateService;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * A client paying online through PayMongo's hosted checkout, and the
 * payment being recorded once PayMongo confirms it.
 *
 * - **Start:** the client picks a method for a payment request, or an amount
 *   toward the balance. The amount, the convenience fee and the total are
 *   all worked out here; the checkout only ever charges what this says.
 *   One checkout per inquiry and request is open at a time: starting another
 *   expires the earlier one.
 * - **Confirm:** nothing the browser or a webhook says is taken as paid.
 *   sync() asks PayMongo for the checkout itself, and only a payment PayMongo
 *   reports as paid, for exactly the total and in pesos, is recorded. The
 *   webhook, the page the client returns to and the sweep (payments:sync)
 *   all call it; whichever comes first records it, and the others find it
 *   done.
 * - **Record:** in one transaction holding the inquiry's row lock: the
 *   ledger row (no one recording it, PayMongo's payment as its reference),
 *   the acknowledgement receipt number, the request paid, payment moved
 *   (InquiryStatusUpdateService::applyOnlinePayment()) and the requests the
 *   payment overtook cancelled. A payment is recorded even when its checkout
 *   was expired or its request withdrawn meanwhile: the money is in.
 */
class OnlinePaymentService
{
    public function __construct(
        public readonly PaymongoClient $paymongo,
        public readonly InquiryRepositoryInterface $inquiries,
        public readonly PaymentRequestService $requests,
        public readonly InquiryStatusUpdateService $statusUpdates,
    ) {}

    /**
     * Open a checkout for the client. Expects OnlinePaymentRules::canPay()
     * checked (InquiryPolicy::pay()); checks the rest again under the lock.
     *
     * @param  int|null  $amountCentavos  The amount toward the balance; ignored for a request, which says its own.
     *
     * @throws ValidationException When the payment cannot be started.
     */
    public function start(User $client, Inquiry $inquiry, ?PaymentRequest $request, ?int $amountCentavos, OnlinePaymentMethod $method): OnlinePayment
    {
        [$payment, $expired] = DB::transaction(function () use ($client, $inquiry, $request, $amountCentavos, $method): array {
            $inquiry = Inquiry::query()->whereKey($inquiry->id)->lockForUpdate()->firstOrFail();

            if (! OnlinePaymentRules::isPayable($inquiry)) {
                throw ValidationException::withMessages(['method' => 'This inquiry is not open for payment right now.']);
            }

            $owed = $this->requests->owedCentavos($inquiry);
            $amount = $request === null ? (int) $amountCentavos : $this->requestAmount($request, $inquiry);
            $minimum = min((int) config('payments.min_centavos'), $owed);

            if ($amount < $minimum || $amount <= 0) {
                throw ValidationException::withMessages(['amount' => 'Pay at least '.OnlinePaymentRules::peso(max($minimum, 1)).'.']);
            }

            if ($amount > $owed) {
                throw ValidationException::withMessages(['amount' => 'Pay at most the balance of '.OnlinePaymentRules::peso(max($owed, 0)).'.']);
            }

            if (! OnlinePaymentRules::isAvailable($method, $amount)) {
                throw ValidationException::withMessages(['method' => 'Choose another way to pay for this amount.']);
            }

            $expired = $this->expireOpenCheckouts($inquiry, $request);
            $figures = ConvenienceFee::for($method, $amount);

            $payment = OnlinePayment::query()->create([
                'inquiry_id' => $inquiry->id,
                'payment_request_id' => $request?->id,
                'paid_by' => $client->id,
                'method' => $method,
                'amount_centavos' => $amount,
                'fee_centavos' => $figures['fee'],
                'total_centavos' => $figures['total'],
                'idempotency_key' => (string) Str::uuid(),
                'status' => OnlinePaymentStatus::Pending,
                'expires_at' => Date::now()->addMinutes((int) config('payments.checkout_minutes')),
            ]);

            return [$payment, $expired];
        });

        $this->requests->expireAtPaymongo($expired);

        try {
            $session = $this->paymongo->createCheckoutSession($this->checkoutAttributes($payment, $client, $inquiry, $request), $payment->idempotency_key);
        } catch (PaymongoException $exception) {
            report($exception);
            $payment->forceFill(['status' => OnlinePaymentStatus::Failed, 'failure_reason' => $exception->getMessage()])->save();

            throw ValidationException::withMessages(['method' => 'We could not open the payment page. Please try again in a moment.']);
        }

        $payment->forceFill([
            'checkout_session_id' => $session['id'],
            'payment_intent_id' => data_get($session, 'attributes.payment_intent.id'),
            'checkout_url' => data_get($session, 'attributes.checkout_url'),
        ])->save();

        return $payment;
    }

    /**
     * Bring the payment up to date with PayMongo: record it once PayMongo
     * reports it paid, or mark it expired once its checkout has run out
     * unpaid. Safe to call any number of times.
     *
     * @throws PaymongoException When PayMongo cannot be asked.
     */
    public function sync(OnlinePayment $payment): OnlinePayment
    {
        if ($payment->isPaid() || $payment->checkout_session_id === null) {
            return $payment;
        }

        $session = $this->paymongo->checkoutSession($payment->checkout_session_id);

        if ((string) data_get($session, 'attributes.metadata.online_payment_id') !== (string) $payment->id) {
            Log::warning('PayMongo checkout does not name its online payment.', ['online_payment_id' => $payment->id]);

            return $payment;
        }

        /** @var list<array<string, mixed>> $payments */
        $payments = (array) data_get($session, 'attributes.payments', []);
        $paid = collect($payments)->first(fn (array $candidate): bool => data_get($candidate, 'attributes.status') === 'paid');

        if (is_array($paid)) {
            return $this->record($payment, $paid);
        }

        if (data_get($session, 'attributes.status') === 'expired' && $payment->isPending()) {
            $payment->forceFill(['status' => OnlinePaymentStatus::Expired])->save();
        }

        return $payment;
    }

    /**
     * Expire a checkout that has run past its time unpaid, here and at
     * PayMongo, after a last look (sync()) in case it was paid.
     *
     * @throws PaymongoException When PayMongo cannot be asked.
     */
    public function expireIfStale(OnlinePayment $payment): OnlinePayment
    {
        $payment = $this->sync($payment);

        if (! $payment->isPending() || $payment->expires_at->isFuture()) {
            return $payment;
        }

        if ($payment->checkout_session_id !== null && ! $this->paymongo->expireCheckoutSession($payment->checkout_session_id)) {
            // Refused: paid or being paid as we asked. Look again; the next sweep settles it.
            return $this->sync($payment);
        }

        $payment->forceFill(['status' => OnlinePaymentStatus::Expired])->save();

        return $payment;
    }

    /**
     * Record a payment PayMongo reports paid.
     *
     * @param  array<string, mixed>  $paymongoPayment  The payment from the checkout session, as PayMongo returned it.
     */
    private function record(OnlinePayment $payment, array $paymongoPayment): OnlinePayment
    {
        $amount = (int) data_get($paymongoPayment, 'attributes.amount');
        $currency = (string) data_get($paymongoPayment, 'attributes.currency');

        if ($amount !== $payment->total_centavos || $currency !== 'PHP') {
            // Never what this checkout charges: left for accounting to look into, not recorded.
            Log::critical('PayMongo reports a paid amount the checkout did not ask for.', ['online_payment_id' => $payment->id, 'amount' => $amount, 'currency' => $currency]);

            return $payment;
        }

        $expired = DB::transaction(function () use ($payment, $paymongoPayment): array {
            $inquiry = Inquiry::query()->whereKey($payment->inquiry_id)->lockForUpdate()->firstOrFail();
            $payment->refresh();

            if ($payment->isPaid()) {
                return [];
            }

            $paidAtUnix = data_get($paymongoPayment, 'attributes.paid_at');
            $paidAt = is_numeric($paidAtUnix) ? Date::createFromTimestamp((int) $paidAtUnix, config('app.timezone')) : Date::now();
            $paymentId = (string) data_get($paymongoPayment, 'id');

            $transaction = $this->inquiries->addPayment($inquiry, OnlinePaymentRules::pesos($payment->amount_centavos), null, $paidAt, $paymentId);
            $receipt = 'AR-'.str_pad((string) DB::selectOne("SELECT nextval('payment_receipt_seq') AS value")->value, 6, '0', STR_PAD_LEFT);
            $source = (array) data_get($paymongoPayment, 'attributes.source', []);
            $isCard = ($source['type'] ?? null) === 'card';
            $brand = $isCard ? Str::limit((string) ($source['brand'] ?? ''), 20, '') : '';

            $payment->forceFill([
                'status' => OnlinePaymentStatus::Paid,
                'payment_id' => $paymentId,
                'paid_at' => $paidAt,
                'card_brand' => $brand === '' ? null : $brand,
                'card_last4' => $isCard && isset($source['last4']) ? substr((string) $source['last4'], -4) : null,
                'paymongo_fee_centavos' => is_numeric(data_get($paymongoPayment, 'attributes.fee')) ? (int) data_get($paymongoPayment, 'attributes.fee') : null,
                'net_centavos' => is_numeric(data_get($paymongoPayment, 'attributes.net_amount')) ? (int) data_get($paymongoPayment, 'attributes.net_amount') : null,
                'payment_transaction_id' => $transaction->id,
                'receipt_number' => $receipt,
                'failure_reason' => null,
            ])->save();

            // Locked like the inquiry, so a withdrawal at the same moment waits for this.
            $request = $payment->payment_request_id === null
                ? null
                : PaymentRequest::query()->whereKey($payment->payment_request_id)->lockForUpdate()->first();

            if ($request !== null && $request->isOpen()) {
                $request->forceFill(['status' => PaymentRequestStatus::Paid, 'paid_at' => $paidAt])->save();
                event(new PaymentRequestChanged($request));
            }

            $this->statusUpdates->applyOnlinePayment($inquiry, "Paid online ({$payment->methodDescription()}), receipt {$receipt}.");

            if ($this->requests->owedCentavos($inquiry) < 0) {
                Log::warning('An online payment took an inquiry past its total.', ['online_payment_id' => $payment->id, 'inquiry_id' => $inquiry->id]);
            }

            $expired = $this->requests->cancelOverBalance($inquiry);

            event(new OnlinePaymentReceived($payment));

            return $expired;
        });

        $this->requests->expireAtPaymongo($expired);

        return $payment;
    }

    /**
     * What a request asks for, while the client may still pay it.
     *
     * @throws ValidationException
     */
    private function requestAmount(PaymentRequest $request, Inquiry $inquiry): int
    {
        $request->refresh();

        if ($request->inquiry_id !== $inquiry->id || $request->status !== PaymentRequestStatus::Open) {
            throw ValidationException::withMessages(['method' => 'This payment request is no longer open.']);
        }

        return $request->amount_centavos;
    }

    /**
     * Expire the checkouts still open for the same inquiry and request (the
     * balance counting as one), here; returns their PayMongo ids to expire
     * there once the transaction has committed.
     *
     * @return list<string>
     */
    private function expireOpenCheckouts(Inquiry $inquiry, ?PaymentRequest $request): array
    {
        $open = OnlinePayment::query()
            ->where('inquiry_id', $inquiry->id)
            ->where('status', OnlinePaymentStatus::Pending->value)
            ->when($request === null, fn ($query) => $query->whereNull('payment_request_id'), fn ($query) => $query->where('payment_request_id', $request?->id))
            ->get();

        $open->each(fn (OnlinePayment $payment) => $payment->forceFill(['status' => OnlinePaymentStatus::Expired])->save());

        return array_values(array_filter($open->map(fn (OnlinePayment $payment): ?string => $payment->checkout_session_id)->all()));
    }

    /** @return array<string, mixed> */
    private function checkoutAttributes(OnlinePayment $payment, User $client, Inquiry $inquiry, ?PaymentRequest $request): array
    {
        $label = $request === null ? 'Payment toward the balance' : $request->label;
        $items = [['name' => "{$label} ({$inquiry->reference})", 'amount' => $payment->amount_centavos, 'currency' => 'PHP', 'quantity' => 1]];

        if ($payment->fee_centavos > 0) {
            $items[] = ['name' => 'Convenience fee', 'amount' => $payment->fee_centavos, 'currency' => 'PHP', 'quantity' => 1];
        }

        return [
            'line_items' => $items,
            'payment_method_types' => [$payment->method->value],
            'success_url' => route('payments.return', $payment),
            'cancel_url' => route('payments.return', [$payment, 'cancelled' => 1]),
            'reference_number' => "{$inquiry->reference}-{$payment->id}",
            'description' => "Regray inquiry {$inquiry->reference}: {$inquiry->name}",
            'send_email_receipt' => false,
            'show_description' => true,
            'show_line_items' => true,
            'billing' => ['name' => $client->name, 'email' => $client->email],
            'metadata' => ['online_payment_id' => (string) $payment->id, 'inquiry_reference' => $inquiry->reference],
        ];
    }
}
