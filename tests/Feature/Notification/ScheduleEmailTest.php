<?php

use App\Enums\BookedByType;
use App\Enums\Role;
use App\Enums\ScheduleEmail;
use App\Enums\ScheduleKind;
use App\Enums\ScheduleStatus;
use App\Models\Schedule;
use App\Models\User;
use App\Notifications\ScheduleUpdatedNotification;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;

/*
 * The email a client gets about their showroom visit: its subject says what
 * happened, it says when the visit is, in Manila, and it leads to their
 * schedule, or, after the visit, to sending an inquiry.
 */

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    $this->client = User::factory()->role(Role::Client)->create(['name' => 'Carla']);
    $this->schedule = new Schedule;
    $this->schedule->forceFill([
        'client_id' => $this->client->id,
        'booked_by' => $this->client->id,
        'booked_by_type' => BookedByType::Client,
        'kind' => ScheduleKind::ShowroomVisit,
        'title' => 'Showroom visit',
        'arrival_at' => CarbonImmutable::parse('2026-10-16 10:00', 'Asia/Manila')->utc(),
        'status' => ScheduleStatus::Confirmed,
    ])->save();
});

function scheduleMail(Schedule $schedule, User $client, ScheduleEmail $step, bool $byClient = false): array
{
    $mail = (new ScheduleUpdatedNotification($schedule, $step, $schedule->arrival_at, $byClient))->toMail($client)->toArray();

    return [$mail['subject'], $mail['actionUrl'], $mail['introLines']];
}

it('says what happened in its subject, for each step', function (ScheduleEmail $step, bool $byClient, string $subject): void {
    [$actual] = scheduleMail($this->schedule, $this->client, $step, $byClient);

    expect($actual)->toBe($subject);
})->with([
    [ScheduleEmail::Requested, false, 'We received your showroom visit request'],
    [ScheduleEmail::Confirmed, false, 'Your showroom visit is confirmed'],
    [ScheduleEmail::Updated, true, 'You updated your showroom visit'],
    [ScheduleEmail::Updated, false, 'Your showroom visit has been updated'],
    [ScheduleEmail::Cancelled, true, 'You cancelled your showroom visit'],
    [ScheduleEmail::Cancelled, false, 'Your showroom visit has been cancelled'],
    [ScheduleEmail::Served, false, 'Thank you for visiting our showroom'],
    [ScheduleEmail::Expired, false, 'Your showroom visit request has expired'],
    [ScheduleEmail::Today, false, 'Reminder: your showroom visit is today'],
    [ScheduleEmail::InAnHour, false, 'Reminder: your showroom visit starts in an hour'],
]);

it('says when the visit is, in Manila', function (): void {
    [, , $lines] = scheduleMail($this->schedule, $this->client, ScheduleEmail::Confirmed);

    expect($lines)->toContain('When: Oct 16, 2026 at 10:00 AM');
});

it('leads to the client\'s schedule, or after the visit to sending an inquiry', function (ScheduleEmail $step, string $route): void {
    [, $url] = scheduleMail($this->schedule, $this->client, $step);

    expect($url)->toBe(route($route));
})->with([
    [ScheduleEmail::Requested, 'profile.schedule'],
    [ScheduleEmail::Cancelled, 'profile.schedule'],
    [ScheduleEmail::Today, 'profile.schedule'],
    [ScheduleEmail::Served, 'quote.inquire'],
]);

it('names the column each reminder is stamped in', function (): void {
    expect(ScheduleEmail::Today->reminderColumn())->toBe('client_day_reminded_for')
        ->and(ScheduleEmail::InAnHour->reminderColumn())->toBe('client_hour_reminded_for')
        ->and(ScheduleEmail::Confirmed->reminderColumn())->toBeNull();
});

it('drops a queued reminder once the visit is no longer confirmed at that time, but never a step', function (): void {
    $today = new ScheduleUpdatedNotification($this->schedule, ScheduleEmail::Today, $this->schedule->arrival_at);
    $soon = new ScheduleUpdatedNotification($this->schedule, ScheduleEmail::InAnHour, $this->schedule->arrival_at);
    $step = new ScheduleUpdatedNotification($this->schedule, ScheduleEmail::Confirmed, $this->schedule->arrival_at);

    expect($today->shouldSend($this->client, 'mail'))->toBeTrue();

    $this->schedule->forceFill(['arrival_at' => $this->schedule->arrival_at->copy()->addHour()])->save();
    expect($today->shouldSend($this->client, 'mail'))->toBeFalse();

    $this->schedule->forceFill(['arrival_at' => $this->schedule->arrival_at->copy()->subHour(), 'status' => ScheduleStatus::Cancelled, 'cancelled_at' => now(), 'cancel_reason' => 'Plans changed'])->save();
    expect($soon->shouldSend($this->client, 'mail'))->toBeFalse()
        ->and($step->shouldSend($this->client, 'mail'))->toBeTrue();
});
