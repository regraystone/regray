<?php

namespace App\Notifications;

use App\Enums\DeliveryMethod;
use App\Models\Inquiry;
use App\Models\InquiryDetailAnswer;
use App\Models\InquiryProject;
use App\Models\InquiryStone;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The email that confirms a client's own inquiry has been received
 * (InquiryNotificationService::submitted()): its reference, what was asked
 * for, and where to follow it.
 *
 * A receipt for something the client did, like a password reset, so it is
 * sent whether or not they want emails from Regray (User::wantsMarketingEmails()).
 * Not sent for an inquiry staff open for a client.
 */
class InquiryReceivedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(
        public readonly Inquiry $inquiry,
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
        $inquiry = $this->inquiry->loadMissing([
            'projects.service:id,name',
            'projects.application:id,name',
            'projects.stones.stone:id,name',
            'projects.detailAnswers.detailField',
            'projects.detailAnswers.option',
            'schedule:id,inquiry_id,arrival_at',
        ]);
        $reference = $inquiry->reference;

        $message = (new MailMessage)
            ->subject("We received your inquiry {$reference}")
            ->greeting('Hi '.($notifiable->name ?? 'there').',')
            ->line('Thank you for your inquiry. We have received it, and our team will review it shortly.')
            ->line("Reference: {$reference}");

        $several = $inquiry->projects->count() > 1;

        foreach ($inquiry->projects as $position => $project) {
            $message->line(($several ? 'Project '.($position + 1).': ' : 'Project: ').$project->name);

            foreach ($this->projectDetails($project) as $line) {
                $message->line($line);
            }
        }

        foreach ($this->siteDetails($inquiry) as $line) {
            $message->line($line);
        }

        return $message
            ->line('You can follow its progress on your Quote page in Regray: its status, your visit, and the quotation once it is ready. We will notify you in Regray whenever it moves, and you can message our team from Messages.')
            ->action('View your inquiry', route('quote.show', $reference))
            ->line("Please mention {$reference} whenever you contact us about this inquiry.");
    }

    /**
     * A project's service, stones and answers, each line only when it has
     * them. A stone carries the slab size and thickness asked of it, and
     * whether it is backlit ("Cosmic Black (160 x 320 cm, 20 mm, backlit)"),
     * so two rows of one stone in different sizes both show; an answer is
     * worded as the inquiry page words it ("Project area (sqm): 3.75",
     * "Fascia: Yes").
     *
     * @return list<string>
     */
    private function projectDetails(InquiryProject $project): array
    {
        $lines = [];

        if ($project->service !== null) {
            $lines[] = 'Service: '.$project->serviceLabel();
        }

        $stones = $project->stones
            ->map(function (InquiryStone $row): ?string {
                $measurements = array_filter([$row->slabSizeLabel(), $row->thicknessLabel(), $row->is_backlit === true ? 'backlit' : null]);

                return $row->stone?->name === null || $measurements === []
                    ? $row->stone?->name
                    : $row->stone->name.' ('.implode(', ', $measurements).')';
            })
            ->filter()
            ->unique()
            ->implode(', ');

        if ($stones !== '') {
            $lines[] = "Stones: {$stones}";
        } elseif ($project->stone_advice_requested) {
            $lines[] = 'Stones: you asked us to recommend one';
        }

        $firstStone = $project->stones->first()?->stone?->name;

        // In the catalogue's order, which is the order the questions are asked in.
        foreach ($project->detailAnswers->sortBy(fn (InquiryDetailAnswer $answer): int => $answer->detailField->sort_order) as $answer) {
            $lines[] = "{$answer->detailField->name}: {$answer->displayValue($firstStone)}";
        }

        return $lines;
    }

    /**
     * Where and when, once for the inquiry: whether it is residential or
     * commercial, how it is got, and the date.
     *
     * @return list<string>
     */
    private function siteDetails(Inquiry $inquiry): array
    {
        $lines = [];

        if ($inquiry->property_type !== null) {
            $lines[] = 'Project type: '.$inquiry->property_type->label();
        }

        $line = $inquiry->address()?->line() ?? '';
        $lines[] = match (true) {
            $inquiry->delivery_method === DeliveryMethod::Delivery => "Delivery: {$line}",
            // Pickup with an address: a project is installed there.
            $inquiry->delivery_method === DeliveryMethod::Pickup => $line === '' ? 'Delivery: you will pick it up' : "Installation: {$line} (you will pick up the rest)",
            default => "Installation: {$line}",
        };

        if ($inquiry->schedule !== null) {
            $lines[] = 'Needed by: '.$inquiry->schedule->arrival_at->copy()->setTimezone((string) config('schedule.timezone'))->format('M j, Y');
        }

        return $lines;
    }
}
