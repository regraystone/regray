<?php

namespace App\Http\Resources\Message;

use App\Models\Message;
use App\Models\OnlinePayment;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * An online payment PayMongo confirmed, as a receipt card in a thread, built
 * from the `payment_receipt_card` message: what was paid toward the
 * inquiry, the convenience fee on top, how, when, the acknowledgement
 * receipt number and PayMongo's reference. Amounts are whole centavos.
 *
 * @mixin Message
 */
class PaymentReceiptCardResource extends JsonResource
{
    public function __construct(Message $message)
    {
        parent::__construct($message);
    }

    /**
     * @return array{receiptNumber: string, amount: int, fee: int, total: int, method: string, paidAt: string, paymongoReference: string, reference: string, inquiryName: string, backJob: array{reference: string, title: string}|null, occurredAt: string}
     */
    public function toArray(Request $request): array
    {
        /** @var OnlinePayment $payment */
        $payment = $this->onlinePayment;

        return [
            'receiptNumber' => (string) $payment->receipt_number,
            'amount' => $payment->amount_centavos,
            'fee' => $payment->fee_centavos,
            'total' => $payment->total_centavos,
            'method' => $payment->methodDescription(),
            'paidAt' => ($payment->paid_at ?? $this->created_at)->toIso8601String(),
            'paymongoReference' => (string) $payment->payment_id,
            'reference' => $this->inquiry->reference ?? '',
            'inquiryName' => $this->inquiry->name ?? '',
            // The out-of-scope back job it paid toward, if any.
            'backJob' => $payment->backJob === null ? null : ['reference' => $payment->backJob->reference, 'title' => $payment->backJob->title],
            'occurredAt' => $this->created_at->toIso8601String(),
        ];
    }
}
