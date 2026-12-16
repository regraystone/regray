<?php

namespace App\Listeners;

use App\Enums\MessageType;
use App\Events\Message\MessageCreated;
use App\Events\Message\MessageUpdated;
use App\Events\OnlinePaymentReceived;
use App\Events\PaymentRequestChanged;
use App\Events\PaymentRequested;
use App\Models\Inquiry;
use App\Repositories\Contracts\ConversationRepositoryInterface;
use App\Repositories\Contracts\MessageRepositoryInterface;
use App\Services\Message\MessageService;
use App\Services\Message\SupportConversationService;
use Illuminate\Contracts\Queue\ShouldQueue;

/**
 * The payment cards in an inquiry's thread
 * (SupportConversationService::cardThreadFor(): its group chat, else its
 * client's Regray Team thread; nowhere for a walk-in, who has no account):
 *
 * - a payment request card for each request accounting sends;
 * - a payment receipt card for each online payment PayMongo confirms;
 * - and, when a request is paid or cancelled, the threads showing its card
 *   are told to fetch it again (MessageUpdated), so it changes in place.
 *
 * Queued, like PostQuotationCard, so posting can never fail the payment.
 * Retries are safe: each card is unique per conversation and subject, and a
 * second insert is ignored.
 */
class PostPaymentCards implements ShouldQueue
{
    public function __construct(
        public readonly ConversationRepositoryInterface $conversations,
        public readonly MessageRepositoryInterface $messages,
        public readonly MessageService $messageService,
        public readonly SupportConversationService $support,
    ) {}

    public function handle(PaymentRequested|OnlinePaymentReceived|PaymentRequestChanged $event): void
    {
        match (true) {
            $event instanceof PaymentRequested => $this->post($event->paymentRequest->inquiry, MessageType::PaymentRequestCard, $event->paymentRequest->id),
            $event instanceof OnlinePaymentReceived => $this->post($event->onlinePayment->inquiry, MessageType::PaymentReceiptCard, $event->onlinePayment->id),
            default => $this->refresh($event->paymentRequest->id),
        };
    }

    private function post(Inquiry $inquiry, MessageType $type, int $subjectId): void
    {
        $conversation = $this->support->cardThreadFor($inquiry);

        if ($conversation === null) {
            return;
        }

        $message = $this->messages->createPaymentCardOnce($conversation->id, $inquiry->id, $type, $subjectId);

        if ($message === null) {
            return;
        }

        $this->conversations->touch($conversation->id);

        broadcast(new MessageCreated($this->messages->loadForDisplay($message), $conversation));
        $this->messageService->announceActivity($conversation, 'inquiry');
    }

    private function refresh(int $paymentRequestId): void
    {
        foreach ($this->messages->paymentRequestCards($paymentRequestId) as $card) {
            broadcast(new MessageUpdated($card, $card->conversation));
        }
    }
}
