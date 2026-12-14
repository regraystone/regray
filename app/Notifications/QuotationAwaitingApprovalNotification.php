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
 * The email that asks the owner sales named to approve a quotation, an
 * inquiry's or a back job's, sent with the bell's "{sales} submitted a
 * quotation…" (QuotationApprovalRequests::notifySubmitted()). It links to
 * the details page, where the owner reads the PDF and approves or rejects it.
 * Nothing reaches the client until they approve.
 */
class QuotationAwaitingApprovalNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Inquiry|BackJob $subject,
        public readonly QuotationApproval $approval,
        public readonly string $submittedBy,
        public readonly int $revision,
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
            ->subject("Quotation to approve: {$reference}")
            ->greeting('Hi '.($notifiable->name ?? 'there').',')
            ->line("{$this->submittedBy} submitted a quotation for {$what} and asked you to approve it.")
            ->line("Revision: {$this->revision}")
            ->line("Quoted total: {$total}")
            ->line("Note: {$this->approval->note}")
            ->action('Review the quotation', $backJob ? route('backlog.show', $reference) : route('inquiry.show', $reference))
            ->line('The client sees nothing until you approve it. If it needs changes, reject it with the reason and sales will send a corrected one.');
    }
}
