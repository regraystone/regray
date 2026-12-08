<?php

use App\Enums\BookedByType;
use App\Enums\Role;
use App\Enums\ScheduleEmail;
use App\Enums\ScheduleKind;
use App\Enums\ScheduleStatus;
use App\Models\Client;
use App\Models\Schedule;
use App\Models\User;
use App\Notifications\ScheduleUpdatedNotification;
use App\Services\ScheduleChangeService;
use Carbon\CarbonImmutable;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Notification;

/*
 * `schedules:remind-clients`: a client with a confirmed showroom visit is
 * emailed at midnight on its day (`day`) and an hour before it (`hour`), each
 * once for the time it is at; moving it re-arms both. "Now" is Friday
 * 16 October 2026, midnight in Manila.
 */

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    $this->travelTo(CarbonImmutable::parse('2026-10-16 00:00', 'Asia/Manila'));
    Notification::fake();
    $this->client = User::factory()->role(Role::Client)->create(['name' => 'Carla']);
    $this->sales = User::factory()->role(Role::Sales)->create(['name' => 'Sam']);
});

/** A visit for `$account` (or the walk-in `$client`) at `$at` in Manila, confirmed by default. */
function confirmedVisit(?User $account, User $sales, string $at, ScheduleKind $kind = ScheduleKind::ShowroomVisit, ScheduleStatus $status = ScheduleStatus::Confirmed, ?Client $client = null): Schedule
{
    $schedule = new Schedule;
    $schedule->forceFill([
        'client_id' => $account?->id,
        'client_record_id' => $client?->id,
        'booked_by' => $sales->id,
        'booked_by_type' => BookedByType::Staff,
        'kind' => $kind,
        'title' => 'Showroom visit',
        'arrival_at' => CarbonImmutable::parse($at, 'Asia/Manila')->utc(),
        'status' => $status,
        'assigned_to' => $sales->id,
        'approved_at' => $status === ScheduleStatus::Confirmed ? now() : null,
    ])->save();

    return $schedule;
}

/** @return list<string> Each reminder `$client` was sent: its step and the visit's time in Manila. */
function remindersTo(User $client): array
{
    return Notification::sent($client, ScheduleUpdatedNotification::class)
        ->map(fn (ScheduleUpdatedNotification $email): string => $email->step->value.' '.$email->arrivalAt->copy()->setTimezone('Asia/Manila')->format('M j H:i'))
        ->values()
        ->all();
}

it('emails each client with a confirmed showroom visit today, at midnight', function (): void {
    $other = User::factory()->role(Role::Client)->create();
    confirmedVisit($this->client, $this->sales, '2026-10-16 10:00');
    confirmedVisit($other, $this->sales, '2026-10-16 23:30');

    $this->artisan('schedules:remind-clients day')->assertSuccessful();

    expect(remindersTo($this->client))->toBe(['today Oct 16 10:00'])
        ->and(remindersTo($other))->toBe(['today Oct 16 23:30']);
});

it('emails nobody at midnight of a visit tomorrow, unconfirmed, an installation, or a walk-in\'s', function (): void {
    confirmedVisit($this->client, $this->sales, '2026-10-17 00:30');
    confirmedVisit($this->client, $this->sales, '2026-10-16 11:00', status: ScheduleStatus::AwaitingSales);
    confirmedVisit($this->client, $this->sales, '2026-10-16 12:00', ScheduleKind::Installation);
    confirmedVisit(null, $this->sales, '2026-10-16 13:00', client: walkInClient());

    $this->artisan('schedules:remind-clients day')->assertSuccessful();

    expect(remindersTo($this->client))->toBe([]);
    Notification::assertNothingSent();
});

it('never sends the same reminder twice', function (): void {
    $visit = confirmedVisit($this->client, $this->sales, '2026-10-16 10:00');

    $this->artisan('schedules:remind-clients day')->assertSuccessful();
    $this->artisan('schedules:remind-clients day')->assertSuccessful();

    expect(remindersTo($this->client))->toBe(['today Oct 16 10:00'])
        ->and($visit->fresh()->client_day_reminded_for->equalTo($visit->arrival_at))->toBeTrue();
});

it('reminds again at the next midnight once the visit is moved to that day', function (): void {
    $visit = confirmedVisit($this->client, $this->sales, '2026-10-16 10:00');
    $this->artisan('schedules:remind-clients day')->assertSuccessful();

    $this->travelTo(CarbonImmutable::parse('2026-10-16 08:00', 'Asia/Manila'));
    $changes = app(ScheduleChangeService::class);
    $changes->update($visit->fresh(), $this->client, 'Showroom visit', CarbonImmutable::parse('2026-10-17 10:00', 'Asia/Manila'), null, 'Tomorrow suits me', null, null);
    $changes->confirm($visit->fresh(), $this->sales, null, null);

    $this->travelTo(CarbonImmutable::parse('2026-10-17 00:00', 'Asia/Manila'));
    $this->artisan('schedules:remind-clients day')->assertSuccessful();

    expect(array_values(array_filter(remindersTo($this->client), fn (string $line): bool => str_starts_with($line, 'today'))))
        ->toBe(['today Oct 16 10:00', 'today Oct 17 10:00']);
});

it('emails the client an hour before their visit, once', function (): void {
    confirmedVisit($this->client, $this->sales, '2026-10-16 10:00');
    confirmedVisit($this->client, $this->sales, '2026-10-16 11:30');
    $this->travelTo(CarbonImmutable::parse('2026-10-16 09:05', 'Asia/Manila'));

    $this->artisan('schedules:remind-clients hour')->assertSuccessful();
    $this->artisan('schedules:remind-clients hour')->assertSuccessful();

    expect(remindersTo($this->client))->toBe(['in_an_hour Oct 16 10:00']);
});

it('does not remind an hour before a visit cancelled after its midnight reminder', function (): void {
    $visit = confirmedVisit($this->client, $this->sales, '2026-10-16 10:00');
    $this->artisan('schedules:remind-clients day')->assertSuccessful();

    app(ScheduleChangeService::class)->cancel($visit->fresh(), $this->client, 'Plans changed', null, null);
    $this->travelTo(CarbonImmutable::parse('2026-10-16 09:05', 'Asia/Manila'));
    $this->artisan('schedules:remind-clients hour')->assertSuccessful();

    expect(collect(remindersTo($this->client))->filter(fn (string $line): bool => str_starts_with($line, ScheduleEmail::InAnHour->value)))->toBeEmpty();
});

it('refuses a window it does not know', function (): void {
    $this->artisan('schedules:remind-clients week')->assertFailed();
});
