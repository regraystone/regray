<?php

namespace App\Notifications;

use App\Models\OnlinePayment;
use App\Services\Payments\OnlinePaymentRules;
use App\Services\Payments\Payable;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The email receipt for an online payment PayMongo confirmed: what was paid
 * toward the inquiry, the convenience fee, how and when, the
 * acknowledgement receipt number and PayMongo's reference. It is an
 * acknowledgement, not the BIR invoice, which the team sends separately.
 * PayMongo's own receipt email is turned off, so this is the only one.
 *
 * About the client's own payment, so it is sent whether or not they want
 * emails from Regray (User::wantsMarketingEmails()).
 */
class PaymentReceivedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly OnlinePayment $payment,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $payment = $this->payment;
        $payable = Payable::forPayment($payment);
        $inquiry = $payable->inquiry;

        $message = (new MailMessage)
            ->subject('Payment received for '.$payable->describe()." ({$payment->receipt_number})")
            ->greeting('Hi '.($notifiable->name ?? 'there').',')
            ->line('Thank you. We have received your payment.')
            ->line("Receipt: {$payment->receipt_number}")
            ->line("Inquiry: {$inquiry->reference} ({$inquiry->name})")
            ->lineIf($payable->backJob !== null, 'Back job: '.$payable->reference().' ('.$payable->name().')')
            ->line('Amount paid toward your project: '.OnlinePaymentRules::peso($payment->amount_centavos));

        if ($payment->fee_centavos > 0) {
            $message->line('Convenience fee: '.OnlinePaymentRules::peso($payment->fee_centavos))
                ->line('Total charged: '.OnlinePaymentRules::peso($payment->total_centavos));
        }

        return $message
            ->line("Paid with: {$payment->methodDescription()}")
            ->line('Paid on: '.$payment->paid_at?->timezone(config('app.timezone'))->format('F j, Y g:i A'))
            ->line("PayMongo reference: {$payment->payment_id}")
            ->action('View your inquiry', route('quote.show', $inquiry->reference))
            ->line('This is an acknowledgement of your payment. Your official invoice follows from our accounting team.');
    }
}
