<?php

namespace App\Http\Resources\Message;

use App\Models\Message;
use App\Models\PaymentRequest;
use App\Models\User;
use App\Services\Payments\OnlinePaymentRules;
use App\Services\Payments\Payable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A payment request as a card in a thread, built from the
 * `payment_request_card` message. It reads the request as it is now, so it
 * shows paid or cancelled in place once that happens.
 *
 * Its Pay figures (each method with its convenience fee) and the place to
 * send the payment are only filled in for a reader who may pay it: the
 * inquiry's own client, while the request is open and the inquiry can be
 * paid (OnlinePaymentRules::canPayFor()). Everyone else sees the card without
 * them. A request on an out-of-scope back job names the back job, and pays
 * toward it. Amounts are whole centavos.
 *
 * @mixin Message
 */
class PaymentRequestCardResource extends JsonResource
{
    public function __construct(Message $message, public readonly ?User $viewer = null)
    {
        parent::__construct($message);
    }

    /**
     * @return array{id: int, label: string, note: string|null, amount: int, status: string, statusLabel: string, cancelReason: string|null, reference: string, inquiryName: string, backJob: array{reference: string, title: string}|null, occurredAt: string, paidAt: string|null, canPay: bool, methods: list<array{method: string, label: string, fee: int, total: int, available: bool, reason: string|null}>, payUrl: string|null}
     */
    public function toArray(Request $request): array
    {
        /** @var PaymentRequest $paymentRequest */
        $paymentRequest = $this->paymentRequest;
        $inquiry = $this->inquiry;
        $backJob = $paymentRequest->back_job_id === null ? null : $paymentRequest->backJob;
        $canPay = $this->viewer !== null && $inquiry !== null && $paymentRequest->isOpen()
            && OnlinePaymentRules::canPayFor($this->viewer, $backJob === null ? Payable::ofInquiry($inquiry) : Payable::ofBackJob($backJob, $inquiry));

        return [
            'id' => $paymentRequest->id,
            'label' => $paymentRequest->label,
            'note' => $paymentRequest->note,
            'amount' => $paymentRequest->amount_centavos,
            'status' => $paymentRequest->status->value,
            'statusLabel' => $paymentRequest->status->label(),
            'cancelReason' => $paymentRequest->cancel_reason,
            'reference' => $inquiry->reference ?? '',
            'inquiryName' => $inquiry->name ?? '',
            'backJob' => $backJob === null ? null : ['reference' => $backJob->reference, 'title' => $backJob->title],
            'occurredAt' => $this->created_at->toIso8601String(),
            'paidAt' => $paymentRequest->paid_at?->toIso8601String(),
            'canPay' => $canPay,
            'methods' => $canPay ? OnlinePaymentRules::methods($paymentRequest->amount_centavos) : [],
            'payUrl' => $canPay ? route('quote.payments.store', $inquiry->reference, absolute: false) : null,
        ];
    }
}
