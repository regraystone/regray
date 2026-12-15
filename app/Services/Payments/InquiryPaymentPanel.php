<?php

namespace App\Services\Payments;

use App\Enums\InquiryStatusTrack;
use App\Enums\OnlinePaymentMethod;
use App\Enums\OnlinePaymentStatus;
use App\Models\BackJob;
use App\Models\Inquiry;
use App\Models\OnlinePayment;
use App\Models\PaymentRequest;
use App\Models\User;
use Illuminate\Support\Facades\Gate;

/**
 * The Online payments panel on an inquiry's page, and on an out-of-scope
 * back job's: what is owed, the payment requests and the receipts of online
 * payments, and what this reader may do. An inquiry's panel holds only its
 * own; each back job's holds its own (Payable::scope()).
 *
 * - **The client** sees it for their own inquiry, with Pay on each open
 *   request and Pay balance while they may pay (OnlinePaymentRules::canPay()),
 *   and the fee rules the dialog shows figures by (ConvenienceFee; the server
 *   charges its own).
 * - **Accounting** (InquiryPolicy::requestPayment()) sees it with Request
 *   payment while the inquiry is payable and its client can pay online
 *   (OnlinePaymentRules::isOpenToClientOf()), and Withdraw on each open
 *   request, which stays even once online payments are off.
 * - **On a back job**, only staff who move its payment
 *   (BackJobPolicy::updateStatus() on payment) see it, with Request payment
 *   and Withdraw as above. A client never opens a back job's page: they pay
 *   its requests from the cards in the inquiry's thread.
 * - Nobody else, nor before payment has started, nor while online payments
 *   are off and nothing was ever asked for or paid online.
 *
 * Amounts are whole centavos.
 */
class InquiryPaymentPanel
{
    public function __construct(
        public readonly PaymentRequestService $requests,
    ) {}

    /** @return array<string, mixed>|null */
    public function for(User $viewer, Inquiry $inquiry): ?array
    {
        $isClient = $inquiry->client_id !== null && $inquiry->client_id === $viewer->id;
        $mayRequest = ! $viewer->isClient() && Gate::forUser($viewer)->allows('requestPayment', $inquiry);

        if ((! $isClient && ! $mayRequest) || $inquiry->payment_status === null) {
            return null;
        }

        $payable = Payable::ofInquiry($inquiry);
        $canPay = $isClient && OnlinePaymentRules::canPayFor($viewer, $payable);

        return $this->build($payable, $isClient, $mayRequest, $canPay, route('inquiries.payment-requests.store', $inquiry->reference, absolute: false));
    }

    /** @return array<string, mixed>|null */
    public function forBackJob(User $viewer, BackJob $backJob): ?array
    {
        $mayRequest = ! $viewer->isClient() && Gate::forUser($viewer)->allows('updateStatus', [$backJob, InquiryStatusTrack::Payment]);

        if (! $mayRequest || $backJob->payment_status === null) {
            return null;
        }

        return $this->build(Payable::ofBackJob($backJob), false, true, false, route('backlog.payment-requests.store', $backJob->reference, absolute: false));
    }

    /** @return array<string, mixed>|null */
    private function build(Payable $payable, bool $isClient, bool $mayRequest, bool $canPay, string $requestUrl): ?array
    {
        $requests = $payable->scope(PaymentRequest::query())->with('requester:id,name')->orderBy('id')->get();
        $receipts = $payable->scope(OnlinePayment::query())->where('status', OnlinePaymentStatus::Paid->value)->orderBy('paid_at')->get();

        if (! config('payments.enabled') && $requests->isEmpty() && $receipts->isEmpty()) {
            return null;
        }

        $canRequest = $mayRequest && $payable->isPayable() && OnlinePaymentRules::isOpenToClientOf($payable->inquiry);

        return [
            'owed' => max($this->requests->owedCentavos($payable), 0),
            'openRequested' => $this->requests->openCentavos($payable),
            'minimum' => (int) config('payments.min_centavos'),
            'canRequest' => $canRequest,
            'requestUrl' => $canRequest ? $requestUrl : null,
            'canPay' => $canPay,
            'payUrl' => $canPay ? route('quote.payments.store', $payable->inquiry->reference, absolute: false) : null,
            'feeRules' => $canPay ? $this->feeRules() : [],
            'qrphMax' => (int) config('payments.qrph_max_centavos'),
            'requests' => $requests->map(fn (PaymentRequest $request): array => [
                'id' => $request->id,
                'label' => $request->label,
                'note' => $request->note,
                'amount' => $request->amount_centavos,
                'status' => $request->status->value,
                'statusLabel' => $request->status->label(),
                'cancelReason' => $request->cancel_reason,
                'requestedBy' => $isClient ? null : $request->requester?->name,
                'createdAt' => $request->created_at->toIso8601String(),
                'paidAt' => $request->paid_at?->toIso8601String(),
                'methods' => $canPay && $request->isOpen() ? OnlinePaymentRules::methods($request->amount_centavos) : [],
                'cancelUrl' => $mayRequest && $request->isOpen() ? route('payment-requests.destroy', $request, absolute: false) : null,
            ])->values()->all(),
            'receipts' => $receipts->map(fn (OnlinePayment $payment): array => [
                'id' => $payment->id,
                'receiptNumber' => (string) $payment->receipt_number,
                'amount' => $payment->amount_centavos,
                'fee' => $payment->fee_centavos,
                'total' => $payment->total_centavos,
                'method' => $payment->methodDescription(),
                'paidAt' => $payment->paid_at?->toIso8601String(),
                'paymongoReference' => (string) $payment->payment_id,
            ])->values()->all(),
        ];
    }

    /**
     * Each method's fee rule, for the dialog's figures on an amount the client types.
     *
     * @return list<array{method: string, label: string, rate: float, fixed: int, passOnFee: bool}>
     */
    private function feeRules(): array
    {
        return array_map(fn (OnlinePaymentMethod $method): array => [
            'method' => $method->value,
            'label' => $method->label(),
            'rate' => (float) config("payments.methods.{$method->value}.rate"),
            'fixed' => (int) config("payments.methods.{$method->value}.fixed_centavos"),
            'passOnFee' => (bool) config("payments.methods.{$method->value}.pass_on_fee"),
        ], OnlinePaymentMethod::cases());
    }
}
