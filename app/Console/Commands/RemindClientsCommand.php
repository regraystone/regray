<?php

namespace App\Console\Commands;

use App\Enums\ScheduleEmail;
use App\Models\Schedule;
use App\Repositories\Contracts\ScheduleRepositoryInterface;
use App\Services\Notification\ScheduleNotificationService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

class RemindClientsCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'schedules:remind-clients {window : day (at midnight, today\'s visits) or hour (the visits in the next hour)}';

    /**
     * The console command description.
     */
    protected $description = 'Email each client with a confirmed showroom visit today, or in the next hour, once for the time it is at.';

    public function __construct(
        public readonly ScheduleRepositoryInterface $scheduleRepository,
        public readonly ScheduleNotificationService $notifications,
    ) {
        parent::__construct();
    }

    /**
     * One at a time, each on its locked row, stamped with the arrival it is
     * reminded of before the email is sent, so a second run, or one cancelled
     * or moved while this runs, is not reminded from a stale read. Not a
     * change to the visit: no revision, audit entry or chat card.
     */
    public function handle(): int
    {
        $reminder = match ($this->argument('window')) {
            'day' => ScheduleEmail::Today,
            'hour' => ScheduleEmail::InAnHour,
            default => null,
        };

        if ($reminder === null) {
            $this->error('The window is either day or hour.');

            return self::FAILURE;
        }

        $now = Date::now();
        $column = (string) $reminder->reminderColumn();
        $reminded = 0;

        foreach ($this->scheduleRepository->dueClientReminderIds($reminder, $now) as $id) {
            $schedule = DB::transaction(function () use ($id, $reminder, $column, $now): ?Schedule {
                $locked = $this->scheduleRepository->findForUpdate($id);

                if (! $locked->isDueClientReminder($reminder, $now)) {
                    return null;
                }

                $this->scheduleRepository->update($locked, [$column => $locked->arrival_at]);

                return $locked;
            });

            if ($schedule !== null) {
                $this->notifications->remindClient($schedule, $reminder);
                $reminded++;
            }
        }

        $this->info("Reminded the clients of {$reminded} showroom visits.");

        return self::SUCCESS;
    }
}
