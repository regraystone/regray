<?php

namespace App\Notifications;

use App\Models\BackJob;
use App\Models\Inquiry;
use App\Models\QuotationApproval;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The email that tells sales the owner rejected a quotation, with the
 * owner's reason, sent with the bell's "{owner} rejected the quotation…"
 * (QuotationApprovalRequests::notifyRejected()). Nothing reached the client;
 * sales corrects it and submits it again from the details page.
 */
class QuotationRejectedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Inquiry|BackJob $subject,
        public readonly QuotationApproval $approval,
        public readonly string $rejectedBy,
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
        $backJob = $this->subject instanceof BackJob;
        $reference = $this->subject->reference;
        $what = $backJob ? "back job {$reference}" : "inquiry {$reference}";
        $total = '₱'.number_format((float) $this->approval->quoted_total, 2);

        return (new MailMessage)
            ->subject("Quotation rejected: {$reference}")
            ->greeting('Hi '.($notifiable->name ?? 'there').',')
            ->line("{$this->rejectedBy} rejected the quotation for {$what} ({$total}).")
            ->line("Reason: {$this->approval->decision_note}")
            ->action('Open it', $backJob ? route('backlog.show', $reference) : route('inquiry.show', $reference))
            ->line('Nothing reached the client. Correct the quotation and submit it again for approval.');
    }
}
