<?php

namespace App\Events;

use App\Models\OnlinePayment;
use Illuminate\Contracts\Events\ShouldDispatchAfterCommit;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Queue\SerializesModels;

/**
 * PayMongo confirmed an online payment and it is in the inquiry's ledger. Dispatched once that has committed: it posts the receipt card (PostPaymentReceiptCard) and tells the client and the staff (SendOnlinePaymentNotifications).
 */
class OnlinePaymentReceived implements ShouldDispatchAfterCommit
{
    use Dispatchable, SerializesModels;

    public function __construct(
        public OnlinePayment $onlinePayment,
    ) {}
}
