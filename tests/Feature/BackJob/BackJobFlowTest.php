<?php

use App\Enums\BackJobHistoryTrack;
use App\Enums\BackJobScheduleStatus;
use App\Enums\BackJobStatus;
use App\Enums\InquiryStatus;
use App\Enums\Role;
use App\Models\BackJob;
use App\Models\BackJobSchedule;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * A back job's in-scope route through the Backlog, step by step, each by the
 * one allowed to take it: the coordinator logs it, the inquiry's sales
 * handler scopes it, the coordinator gives it to logistics, logistics
 * proposes a visit, the coordinator approves it, logistics works it.
 */

beforeEach(function (): void {
    seedInquiryCatalog();
    Storage::fake(config('inquiry.disk'));

    $this->client = User::factory()->role(Role::Client)->create();
    $this->sales = User::factory()->role(Role::Sales)->create();
    $this->coordinator = User::factory()->role(Role::ServiceCoordinator)->create();
    $this->otherCoordinator = User::factory()->role(Role::ServiceCoordinator)->create();
    $this->logistics = User::factory()->role(Role::Logistics)->create();
    $this->otherLogistics = User::factory()->role(Role::Logistics)->create();
    $this->owner = User::factory()->role(Role::Owner)->create();

    $this->inquiry = makeInquiry($this->client, attributes: ['reference' => 'INQ-F1', 'status' => InquiryStatus::Closed]);
    $this->inquiry->forceFill(['coordinator_id' => $this->coordinator->id])->save();
    assignInquiry($this->inquiry, $this->sales);
});

/** Log one through the route, as the coordinator. */
function logBackJob(object $test, array $data = []): BackJob
{
    $test->actingAs($test->coordinator)
        ->post(route('backlog.store', 'INQ-F1'), ['title' => 'Loose tile', 'concern' => 'By the kitchen door.', ...$data])
        ->assertSessionHasNoErrors()
        ->assertRedirect();

    return BackJob::query()->latest('id')->firstOrFail();
}

/** Logged, scoped in, and given to logistics. */
function handedOffBackJob(object $test): BackJob
{
    $backJob = logBackJob($test);
    $test->actingAs($test->sales)->post(route('backlog.scope', $backJob->reference), ['scope' => 'in_scope'])->assertSessionHasNoErrors();
    $test->actingAs($test->coordinator)->post(route('backlog.hand-off', $backJob->reference))->assertSessionHasNoErrors();

    return $backJob->refresh();
}

function proposeVisit(object $test, User $by, BackJob $backJob, string $when = '+3 days'): void
{
    $test->actingAs($by)
        ->post(route('backlog.schedules.store', $backJob->reference), ['startsAt' => now()->modify($when)->format('Y-m-d\TH:i')])
        ->assertSessionHasNoErrors();
}

it('lets the coordinator log a back job with photos, and tells the sales handler', function (): void {
    $backJob = logBackJob($this, ['photos' => [UploadedFile::fake()->image('door.jpg')]]);
    $file = $backJob->files()->sole();

    expect($backJob->reference)->toStartWith('BJ-')
        ->and($backJob->coordinator_id)->toBe($this->coordinator->id)
        ->and($backJob->status)->toBe(BackJobStatus::AwaitingScope)
        ->and($backJob->files()->count())->toBe(1)
        ->and($backJob->history()->sole()->track)->toBe(BackJobHistoryTrack::Logged)
        ->and(UserNotification::query()->where('user_id', $this->sales->id)->exists())->toBeTrue();

    Storage::disk(config('inquiry.disk'))->assertExists($file->path);

    $this->actingAs($this->coordinator)
        ->get(route('backlog.files', [$backJob->reference, $file->stored_name]))
        ->assertOk();
    $this->actingAs($this->client)
        ->get(route('backlog.files', [$backJob->reference, $file->stored_name]))
        ->assertForbidden();
});

it('lets only the inquiry\'s own coordinator (or the owner) log one, and only on a closed inquiry', function (): void {
    $this->actingAs($this->otherCoordinator)
        ->post(route('backlog.store', 'INQ-F1'), ['title' => 'Loose tile', 'concern' => 'By the door.'])
        ->assertForbidden();

    $this->actingAs($this->owner)
        ->post(route('backlog.store', 'INQ-F1'), ['title' => 'Loose tile', 'concern' => 'By the door.'])
        ->assertSessionHasNoErrors();
    expect(BackJob::query()->sole()->coordinator_id)->toBe($this->coordinator->id, 'the inquiry\'s coordinator owns it');

    $open = makeInquiry($this->client, attributes: ['reference' => 'INQ-F2', 'status' => InquiryStatus::Installation]);
    $this->actingAs($this->owner)
        ->post(route('backlog.store', $open->reference), ['title' => 'Loose tile', 'concern' => 'By the door.'])
        ->assertSessionHasErrors('inquiry');
});

it('takes the in-scope route to completed', function (): void {
    $backJob = logBackJob($this);

    // Only the inquiry's sales handler decides the scope.
    $otherSales = User::factory()->role(Role::Sales)->create();
    $this->actingAs($otherSales)->post(route('backlog.scope', $backJob->reference), ['scope' => 'in_scope'])->assertNotFound();
    $this->actingAs($this->sales)->post(route('backlog.scope', $backJob->reference), ['scope' => 'in_scope'])->assertSessionHasNoErrors();
    $this->actingAs($this->sales)->post(route('backlog.scope', $backJob->reference), ['scope' => 'out_of_scope'])->assertSessionHasErrors('backJob');
    expect($backJob->refresh()->status)->toBe(BackJobStatus::ForLogistics);

    // Only its coordinator gives it to logistics, who are all told.
    $this->actingAs($this->otherCoordinator)->post(route('backlog.hand-off', $backJob->reference))->assertForbidden();
    $this->actingAs($this->coordinator)->post(route('backlog.hand-off', $backJob->reference))->assertSessionHasNoErrors();
    expect($backJob->refresh()->status)->toBe(BackJobStatus::WithLogistics)
        ->and(UserNotification::query()->whereIn('user_id', [$this->logistics->id, $this->otherLogistics->id])->count())->toBe(2);

    // A visit in the past is refused; the first to propose one takes the back job.
    $this->actingAs($this->logistics)
        ->post(route('backlog.schedules.store', $backJob->reference), ['startsAt' => now()->subHour()->format('Y-m-d\TH:i')])
        ->assertSessionHasErrors('startsAt');
    proposeVisit($this, $this->logistics, $backJob);
    expect($backJob->refresh()->logistics_id)->toBe($this->logistics->id)
        ->and($backJob->status)->toBe(BackJobStatus::ScheduleProposed);

    // One waits at a time.
    $this->actingAs($this->otherLogistics)
        ->post(route('backlog.schedules.store', $backJob->reference), ['startsAt' => now()->addDays(4)->format('Y-m-d\TH:i')])
        ->assertSessionHasErrors('backJob');

    // A rejection needs a reason; then logistics proposes again.
    $waiting = $backJob->proposedSchedule();
    $this->actingAs($this->coordinator)->post(route('backlog.schedules.reject', [$backJob->reference, $waiting->id]))->assertSessionHasErrors('note');
    $this->actingAs($this->coordinator)->post(route('backlog.schedules.reject', [$backJob->reference, $waiting->id]), ['note' => 'Client is away.'])->assertSessionHasNoErrors();
    expect($backJob->refresh()->status)->toBe(BackJobStatus::ScheduleRejected);

    proposeVisit($this, $this->otherLogistics, $backJob, '+5 days');
    expect($backJob->refresh()->logistics_id)->toBe($this->logistics->id, 'the first proposer keeps it');
    $this->actingAs($this->coordinator)->post(route('backlog.schedules.approve', [$backJob->reference, $backJob->proposedSchedule()->id]))->assertSessionHasNoErrors();
    expect($backJob->refresh()->status)->toBe(BackJobStatus::Scheduled);

    // A reschedule supersedes the approved visit once approved.
    $first = $backJob->approvedSchedule();
    proposeVisit($this, $this->logistics, $backJob, '+6 days');
    expect($backJob->refresh()->status)->toBe(BackJobStatus::Scheduled, 'the approved one stands meanwhile');
    $this->actingAs($this->coordinator)->post(route('backlog.schedules.approve', [$backJob->reference, $backJob->proposedSchedule()->id]))->assertSessionHasNoErrors();
    expect(BackJobSchedule::query()->findOrFail($first->id)->status)->toBe(BackJobScheduleStatus::Superseded);

    // Logistics works it; completed is final, and nothing more moves.
    $this->actingAs($this->otherLogistics)->post(route('backlog.process', $backJob->reference), ['to' => 'in_progress', 'note' => 'On site.'])->assertSessionHasNoErrors();
    $this->actingAs($this->coordinator)->post(route('backlog.cancel', $backJob->reference), ['reason' => 'No.'])->assertSessionHasErrors('backJob');
    $this->actingAs($this->logistics)->post(route('backlog.process', $backJob->reference), ['to' => 'completed', 'note' => 'Tile reset.'])->assertSessionHasNoErrors();
    expect($backJob->refresh()->status)->toBe(BackJobStatus::Completed)
        ->and($backJob->completed_at)->not->toBeNull();
    $this->actingAs($this->logistics)->post(route('backlog.process', $backJob->reference), ['to' => 'on_hold', 'note' => 'Again.'])->assertSessionHasErrors('to');
});

it('lets the coordinator edit until the scope is decided, and cancel with a reason', function (): void {
    $backJob = logBackJob($this);

    $this->actingAs($this->coordinator)->post(route('backlog.update', $backJob->reference), ['title' => 'Cracked tile', 'concern' => 'Cracked, not loose.'])->assertSessionHasNoErrors();
    expect($backJob->refresh()->title)->toBe('Cracked tile');

    $this->actingAs($this->coordinator)->post(route('backlog.cancel', $backJob->reference))->assertSessionHasErrors('reason');
    $this->actingAs($this->coordinator)->post(route('backlog.cancel', $backJob->reference), ['reason' => 'Fixed by the client.'])->assertSessionHasNoErrors();
    expect($backJob->refresh()->status)->toBe(BackJobStatus::Cancelled);

    $this->actingAs($this->coordinator)->post(route('backlog.update', $backJob->reference), ['title' => 'Again', 'concern' => 'Again.'])->assertSessionHasErrors('backJob');
});

it('lets the owner stand in for the coordinator', function (): void {
    $backJob = logBackJob($this);
    $this->actingAs($this->sales)->post(route('backlog.scope', $backJob->reference), ['scope' => 'in_scope']);

    $this->actingAs($this->owner)->post(route('backlog.hand-off', $backJob->reference))->assertSessionHasNoErrors();
    proposeVisit($this, $this->logistics, $backJob);
    $this->actingAs($this->owner)->post(route('backlog.schedules.approve', [$backJob->reference, $backJob->refresh()->proposedSchedule()->id]))->assertSessionHasNoErrors();

    expect($backJob->refresh()->status)->toBe(BackJobStatus::Scheduled);
});

it('filters the Backlog by status, what waits on each role, and shows the back job\'s page', function (): void {
    $backJob = handedOffBackJob($this);
    $options = fn (Assert $page): array => array_column($page->toArray()['props']['statusOptions'], 'label', 'value');

    $this->actingAs($this->logistics)->get(route('backlog.index'))
        ->assertOk()
        ->assertInertia(function (Assert $page) use ($options, $backJob): void {
            $page->component('backlog')
                ->where('filters.status', 'all')
                ->where('backJobs.data.0.reference', $backJob->reference)
                ->where('backJobs.data.0.actions', ['propose']);

            expect($options($page))->toBe([
                'all' => 'All statuses',
                'mine' => 'Needs my action (1)',
                'open' => 'Open',
                'scheduling' => 'Scheduling',
                'in_progress' => 'In progress',
                'completed' => 'Completed',
                'cancelled' => 'Cancelled or declined',
            ]);
        });

    $this->actingAs($this->logistics)->get(route('backlog.index', ['status' => 'mine']))
        ->assertInertia(fn (Assert $page) => $page->where('filters.status', 'mine')->has('backJobs.data', 1));
    $this->actingAs($this->logistics)->get(route('backlog.index', ['status' => 'completed']))
        ->assertInertia(fn (Assert $page) => $page->where('filters.status', 'completed')->has('backJobs.data', 0));
    // An unknown choice is All statuses.
    $this->actingAs($this->logistics)->get(route('backlog.index', ['status' => 'bogus']))
        ->assertInertia(fn (Assert $page) => $page->where('filters.status', 'all')->has('backJobs.data', 1));

    $this->actingAs($this->coordinator)->get(route('backlog.index', ['status' => 'mine']))
        ->assertInertia(fn (Assert $page) => $page->has('backJobs.data', 0)
            ->where('loggableInquiries.0.reference', 'INQ-F1'));

    // No role of the owner's waits on a back job: no Needs my action.
    $this->actingAs($this->owner)->get(route('backlog.index', ['status' => 'mine']))
        ->assertInertia(function (Assert $page) use ($options): void {
            $page->where('filters.status', 'all');
            expect($options($page))->not->toHaveKey('mine');
        });

    $this->actingAs($this->otherCoordinator)->get(route('backlog.show', $backJob->reference))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('back-job-details')
            ->where('backJob.actions', [])
            ->has('backJob.history', 3));

    $this->actingAs($this->client)->get(route('backlog.show', $backJob->reference))->assertForbidden();
});

it('puts an approved visit on the Schedule page for Backlog readers only', function (): void {
    $backJob = handedOffBackJob($this);
    proposeVisit($this, $this->logistics, $backJob, '+1 day');

    $query = ['from' => now()->startOfDay()->toIso8601String(), 'to' => now()->addDays(7)->toIso8601String()];

    $this->actingAs($this->coordinator)->get(route('schedule.index', $query))
        ->assertInertia(fn (Assert $page) => $page->has('backJobVisits', 0));

    $this->actingAs($this->coordinator)->post(route('backlog.schedules.approve', [$backJob->reference, $backJob->refresh()->proposedSchedule()->id]));

    $this->actingAs($this->coordinator)->get(route('schedule.index', $query))
        ->assertInertia(fn (Assert $page) => $page->has('backJobVisits', 1)
            ->where('backJobVisits.0.backJobReference', $backJob->reference));

    $marketing = User::factory()->role(Role::Marketing)->create();
    $this->actingAs($marketing)->get(route('schedule.index', $query))
        ->assertInertia(fn (Assert $page) => $page->has('backJobVisits', 0));
});

it('links a back job\'s notification to the back job for staff who read it', function (): void {
    $backJob = logBackJob($this);
    $notification = UserNotification::query()->where('user_id', $this->sales->id)->sole();

    $this->actingAs($this->sales)
        ->postJson(route('notifications.open', $notification))
        ->assertOk()
        ->assertJsonPath('url', route('backlog.show', $backJob->reference));
});
