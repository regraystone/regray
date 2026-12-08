<?php

namespace App\Notifications;

use App\Enums\ScheduleEmail;
use App\Enums\ScheduleStatus;
use App\Models\Schedule;
use Carbon\CarbonInterface;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * The email that tells a client about their showroom visit: each step the
 * bell tells them of (ScheduleNotificationService), and the reminders at
 * midnight on the day and an hour before (`schedules:remind-clients`).
 * `$arrivalAt` is the visit's time as the step left it; `$byClient` is set
 * when the client updated or cancelled it themselves.
 *
 * About the client's own visit, so it is sent whether or not they want
 * emails from Regray (User::wantsMarketingEmails()).
 */
class ScheduleUpdatedNotification extends Notification implements ShouldQueue
{
    use Queueable;

    /** A visit deleted before the email went out has nothing left to tell. */
    public bool $deleteWhenMissingModels = true;

    public function __construct(
        public readonly Schedule $schedule,
        public readonly ScheduleEmail $step,
        public readonly CarbonInterface $arrivalAt,
        public readonly bool $byClient = false,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    /**
     * A reminder still waiting in the queue is dropped once the visit is no
     * longer confirmed at the time it was for: cancelled, or moved. A step
     * is always sent, as it says what happened then.
     */
    public function shouldSend(object $notifiable, string $channel): bool
    {
        if ($this->step->reminderColumn() === null) {
            return true;
        }

        return $this->schedule->status === ScheduleStatus::Confirmed
            && $this->schedule->arrival_at->equalTo($this->arrivalAt);
    }

    public function toMail(object $notifiable): MailMessage
    {
        $message = (new MailMessage)
            ->subject($this->subject())
            ->greeting('Hi '.($notifiable->name ?? 'there').',')
            ->line($this->explanation())
            ->line('When: '.$this->arrivalAt->copy()->setTimezone((string) config('schedule.timezone'))->format('M j, Y \a\t g:i A'));

        if ($this->step === ScheduleEmail::Served) {
            return $message
                ->action('Send an inquiry', route('quote.inquire'))
                ->line('Or message our team from Messages in Regray with any questions.');
        }

        return $message
            ->action('View your schedule', route('profile.schedule'))
            ->line('Questions? Message our team from Messages in Regray.');
    }

    private function subject(): string
    {
        return match ($this->step) {
            ScheduleEmail::Requested => 'We received your showroom visit request',
            ScheduleEmail::Confirmed => 'Your showroom visit is confirmed',
            ScheduleEmail::Updated => $this->byClient ? 'You updated your showroom visit' : 'Your showroom visit has been updated',
            ScheduleEmail::Cancelled => $this->byClient ? 'You cancelled your showroom visit' : 'Your showroom visit has been cancelled',
            ScheduleEmail::Served => 'Thank you for visiting our showroom',
            ScheduleEmail::Expired => 'Your showroom visit request has expired',
            ScheduleEmail::Today => 'Reminder: your showroom visit is today',
            ScheduleEmail::InAnHour => 'Reminder: your showroom visit starts in an hour',
        };
    }

    /** What happened, and what happens next. */
    private function explanation(): string
    {
        return match ($this->step) {
            ScheduleEmail::Requested => 'Thank you for booking a showroom visit. Our team will confirm it shortly, and we will email you once it is confirmed.',
            ScheduleEmail::Confirmed => 'Your showroom visit is confirmed. We look forward to seeing you.',
            ScheduleEmail::Updated => $this->byClient
                ? 'You have changed your showroom visit. Our team will confirm the new time.'
                : 'Your showroom visit has been changed. The time below is the new one.',
            ScheduleEmail::Cancelled => $this->byClient
                ? 'You have cancelled your showroom visit, as you asked. You can book another one whenever you like.'
                : 'Your showroom visit has been cancelled. You can book another one whenever you like.',
            ScheduleEmail::Served => 'Thank you for visiting our showroom. When you are ready for your project, send us an inquiry and we will prepare a quotation for you.',
            ScheduleEmail::Expired => 'Your showroom visit request has expired before it could be confirmed. You can book another one whenever you like.',
            ScheduleEmail::Today => 'This is a reminder that your showroom visit is today. We look forward to seeing you.',
            ScheduleEmail::InAnHour => 'This is a reminder that your showroom visit starts in about an hour. We look forward to seeing you.',
        };
    }
}
