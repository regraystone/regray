<?php

namespace App\Events;

use App\Models\PaymentRequest;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * A payment request was paid or cancelled. Dispatched once it has committed, so the threads showing its card fetch it again (RefreshPaymentRequestCards).
 */
class PaymentRequestChanged implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public PaymentRequest $paymentRequest,
    ) {}
}
