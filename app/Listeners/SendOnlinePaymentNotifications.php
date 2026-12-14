<?php

namespace App\Listeners;

use App\Events\OnlinePaymentReceived;
use App\Services\Notification\InquiryNotificationService;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * Tells the client and the inquiry's staff about an online payment
 * (InquiryNotificationService::onlinePaymentReceived()). Queued, so telling
 * them can never fail recording the payment.
 */
class SendOnlinePaymentNotifications implements ShouldQueue
{
    public function __construct(
        public readonly InquiryNotificationService $notifications,
    ) {}

    public function handle(OnlinePaymentReceived $event): void
    {
        $this->notifications->onlinePaymentReceived($event->onlinePayment);
    }
}
