<?php

namespace App\Events;

use App\Models\PaymentRequest;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * Accounting asked the client to pay an amount online. Dispatched once it has committed; it posts the request's card in the inquiry's thread (PostPaymentRequestCard).
 */
class PaymentRequested implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public PaymentRequest $paymentRequest,
    ) {}
}
