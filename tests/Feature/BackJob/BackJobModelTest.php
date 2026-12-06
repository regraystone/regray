<?php

use App\Enums\BackJobHistoryTrack;
use App\Enums\BackJobScheduleStatus;
use App\Enums\BackJobStatus;
use App\Enums\BackJobStatusGroup;
use App\Enums\InquiryStatus;
use App\Enums\InquiryStatusTrack;
use App\Enums\Role;
use App\Models\BackJob;
use App\Models\BackJobStatusHistory;
use App\Models\User;
use App\Repositories\Contracts\BackJobRepositoryInterface;
use App\Services\BackJobStatusRules;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/*
 * Back jobs as stored: the status each is shown at (the PHP and SQL rules
 * agree), what each state allows (BackJobStatusRules), and what the database
 * itself refuses.
 */

beforeEach(function (): void {
    seedInquiryCatalog();
    $this->client = User::factory()->role(Role::Client)->create();
    $this->coordinator = User::factory()->role(Role::ServiceCoordinator)->create();
    $this->logistics = User::factory()->role(Role::Logistics)->create();
    $this->closed = makeInquiry($this->client, attributes: ['reference' => 'INQ-B1', 'status' => InquiryStatus::Closed]);
});

/** The states a back job can be in, each with the status it shows. */
function backJobStates(User $logistics): array
{
    $handedOff = ['scope' => 'in_scope', 'scope_decided_at' => now(), 'handed_off_at' => now()];
    $taken = [...$handedOff, 'logistics_id' => $logistics->id];
    $quoted = ['scope' => 'out_of_scope', 'scope_decided_at' => now(), 'quoted_total' => '1500.00', 'quote_revision' => 1];

    return [
        'awaiting_scope' => [[], []],
        'for_quotation' => [['scope' => 'out_of_scope', 'scope_decided_at' => now()], []],
        'quoted' => [[...$quoted, 'sales_status' => 'quoted'], []],
        'revision' => [[...$quoted, 'sales_status' => 'revision', 'quote_revision' => 2], []],
        'awaiting_payment' => [[...$quoted, 'sales_status' => 'won'], []],
        'awaiting_payment, billed' => [[...$quoted, 'sales_status' => 'won', 'payment_status' => 'awaiting', 'contract_total' => '1500.00'], []],
        'for_logistics, in scope' => [['scope' => 'in_scope', 'scope_decided_at' => now()], []],
        'for_logistics, paid in part' => [[...$quoted, 'sales_status' => 'won', 'payment_status' => 'partial', 'contract_total' => '1500.00'], []],
        'with_logistics' => [$handedOff, []],
        'schedule_proposed' => [$taken, [BackJobScheduleStatus::Proposed]],
        'schedule_rejected' => [$taken, [BackJobScheduleStatus::Rejected]],
        'schedule_proposed again after a rejection' => [$taken, [BackJobScheduleStatus::Rejected, BackJobScheduleStatus::Proposed]],
        'scheduled' => [$taken, [BackJobScheduleStatus::Approved]],
        'scheduled, a reschedule waiting' => [$taken, [BackJobScheduleStatus::Superseded, BackJobScheduleStatus::Approved, BackJobScheduleStatus::Proposed]],
        'in_progress' => [[...$taken, 'process_status' => 'in_progress'], [BackJobScheduleStatus::Approved]],
        'on_hold' => [[...$taken, 'process_status' => 'on_hold'], [BackJobScheduleStatus::Approved]],
        'delayed' => [[...$taken, 'process_status' => 'delayed'], [BackJobScheduleStatus::Approved]],
        'completed' => [[...$taken, 'process_status' => 'completed', 'completed_at' => now()], [BackJobScheduleStatus::Approved]],
        'declined' => [[...$quoted, 'sales_status' => 'rejected'], []],
        'cancelled' => [['cancelled_at' => now(), 'cancel_reason' => 'Fixed by the client.'], []],
    ];
}

it('shows each back job at the same status in PHP and in SQL', function (): void {
    foreach (backJobStates($this->logistics) as $case => [$attributes, $visits]) {
        $backJob = makeBackJob($this->closed, $this->coordinator, $attributes);

        foreach ($visits as $status) {
            backJobVisit($backJob, $status);
        }

        $expected = BackJobStatus::from(explode(',', str_replace(' again after a rejection', '', $case))[0]);
        $php = BackJob::query()->findOrFail($backJob->id)->status;
        $sql = BackJob::query()->withDisplayStatus()->findOrFail($backJob->id)->getAttribute('display_status');

        expect($php)->toBe($expected, "PHP: {$case}")
            ->and($sql)->toBe($expected->value, "SQL: {$case}")
            ->and(BackJob::query()->whereKey($backJob->id)->inStatusGroup($expected->group())->exists())->toBeTrue("group: {$case}");
    }
});

it('says what each state allows', function (): void {
    $states = backJobStates($this->logistics);
    $make = function (string $case) use ($states): BackJob {
        [$attributes, $visits] = $states[$case];
        $backJob = makeBackJob($this->closed, $this->coordinator, $attributes);

        foreach ($visits as $status) {
            backJobVisit($backJob, $status);
        }

        return $backJob->refresh();
    };

    $new = $make('awaiting_scope');
    expect(BackJobStatusRules::canEdit($new))->toBeTrue()
        ->and(BackJobStatusRules::canDecideScope($new))->toBeTrue()
        ->and(BackJobStatusRules::canCancel($new))->toBeTrue()
        ->and(BackJobStatusRules::canHandOff($new))->toBeFalse()
        ->and(BackJobStatusRules::canMove($new, InquiryStatusTrack::Sales))->toBeFalse();

    $inScope = $make('for_logistics, in scope');
    expect(BackJobStatusRules::canEdit($inScope))->toBeFalse('the scope is decided')
        ->and(BackJobStatusRules::canHandOff($inScope))->toBeTrue()
        ->and(BackJobStatusRules::canProposeSchedule($inScope))->toBeFalse('not handed off');

    $forQuotation = $make('for_quotation');
    expect(BackJobStatusRules::canMove($forQuotation, InquiryStatusTrack::Sales))->toBeTrue()
        ->and(BackJobStatusRules::targetsFor($forQuotation, InquiryStatusTrack::Sales))->toBe(['quoted'])
        ->and(BackJobStatusRules::canHandOff($forQuotation))->toBeFalse('not paid');

    $won = $make('awaiting_payment');
    expect(BackJobStatusRules::canMove($won, InquiryStatusTrack::Payment))->toBeTrue()
        ->and(BackJobStatusRules::canMove($won, InquiryStatusTrack::Sales))->toBeFalse('won is final');

    $paid = $make('for_logistics, paid in part');
    expect(BackJobStatusRules::canHandOff($paid))->toBeTrue()
        ->and(BackJobStatusRules::canCancel($paid))->toBeFalse('money is in')
        ->and(BackJobStatusRules::targetsFor($paid, InquiryStatusTrack::Payment))->toBe(['fully_paid']);

    $withLogistics = $make('with_logistics');
    expect(BackJobStatusRules::canProposeSchedule($withLogistics))->toBeTrue()
        ->and(BackJobStatusRules::canMove($withLogistics, InquiryStatusTrack::Process))->toBeFalse('no approved visit');

    $proposed = $make('schedule_proposed');
    expect(BackJobStatusRules::canProposeSchedule($proposed))->toBeFalse('one is waiting')
        ->and(BackJobStatusRules::canDecideSchedule($proposed))->toBeTrue();

    $scheduled = $make('scheduled');
    expect(BackJobStatusRules::canMove($scheduled, InquiryStatusTrack::Process))->toBeTrue()
        ->and(BackJobStatusRules::canProposeSchedule($scheduled))->toBeTrue('a reschedule')
        ->and(BackJobStatusRules::targetsFor($scheduled, InquiryStatusTrack::Process))->toBe(['in_progress', 'on_hold', 'delayed', 'completed']);

    $working = $make('in_progress');
    expect(BackJobStatusRules::canCancel($working))->toBeFalse('logistics is working it');

    foreach (['completed', 'declined', 'cancelled'] as $case) {
        $finished = $make($case);

        expect(BackJobStatusRules::isOpen($finished))->toBeFalse($case)
            ->and(BackJobStatusRules::canCancel($finished))->toBeFalse($case)
            ->and(BackJobStatusRules::canProposeSchedule($finished))->toBeFalse($case)
            ->and(BackJobStatusRules::canMove($finished, InquiryStatusTrack::Process))->toBeFalse($case);
    }
});

it('lists the statuses under each Backlog status filter group', function (): void {
    expect(array_map(fn (BackJobStatus $status): string => $status->value, BackJobStatusGroup::Scheduling->statuses()))
        ->toBe(['with_logistics', 'schedule_proposed', 'schedule_rejected', 'scheduled'])
        ->and(BackJobStatusGroup::Cancelled->statuses())->toBe([BackJobStatus::Declined, BackJobStatus::Cancelled]);
});

it('takes a back job only on a closed inquiry, owned by a service coordinator', function (): void {
    $open = makeInquiry($this->client, attributes: ['reference' => 'INQ-B2', 'status' => InquiryStatus::Installation]);

    expect(fn () => DB::transaction(fn () => makeBackJob($open, $this->coordinator)))
        ->toThrow(QueryException::class, 'A back job is only for a closed inquiry.');

    expect(fn () => DB::transaction(fn () => makeBackJob($this->closed, $this->logistics)))
        ->toThrow(QueryException::class, 'Only a service coordinator can own a back job.');

    $backJob = makeBackJob($this->closed, $this->coordinator, ['scope' => 'in_scope', 'scope_decided_at' => now(), 'handed_off_at' => now()]);

    expect(fn () => DB::transaction(fn () => $backJob->forceFill(['logistics_id' => $this->coordinator->id])->save()))
        ->toThrow(QueryException::class, 'Only someone from logistics can take a back job.');
});

it('refuses the states a back job can never be in', function (string $constraint, array $attributes): void {
    $backJob = makeBackJob($this->closed, $this->coordinator);

    // Written raw, past the model's enum casts, so the database alone answers.
    expect(fn () => DB::transaction(fn () => DB::table('back_jobs')->where('id', $backJob->id)->update($attributes)))
        ->toThrow(QueryException::class, $constraint);
})->with([
    'quoted before the scope' => ['chk_back_jobs_sales_out_of_scope', ['sales_status' => 'quoted']],
    'billed before quoted' => ['chk_back_jobs_payment_after_won', ['payment_status' => 'awaiting']],
    'quoted in scope' => ['chk_back_jobs_sales_out_of_scope', ['scope' => 'in_scope', 'scope_decided_at' => now(), 'sales_status' => 'quoted']],
    'billed before won' => ['chk_back_jobs_payment_after_won', ['scope' => 'out_of_scope', 'scope_decided_at' => now(), 'sales_status' => 'quoted', 'payment_status' => 'awaiting']],
    'handed off unpaid' => ['chk_back_jobs_hand_off', ['scope' => 'out_of_scope', 'scope_decided_at' => now(), 'handed_off_at' => now()]],
    'worked before handed off' => ['chk_back_jobs_process_after_hand_off', ['process_status' => 'in_progress']],
    'an inquiry process value' => ['chk_back_jobs_process_status', ['scope' => 'in_scope', 'scope_decided_at' => now(), 'handed_off_at' => now(), 'process_status' => 'measure']],
    'completed with no date' => ['chk_back_jobs_completed', ['scope' => 'in_scope', 'scope_decided_at' => now(), 'handed_off_at' => now(), 'process_status' => 'completed']],
    'cancelled with no reason' => ['chk_back_jobs_cancelled', ['cancelled_at' => now()]],
    'cancelled while worked' => ['chk_back_jobs_cancel_before_work', ['scope' => 'in_scope', 'scope_decided_at' => now(), 'handed_off_at' => now(), 'process_status' => 'on_hold', 'cancelled_at' => now(), 'cancel_reason' => 'No.']],
    'a scope with no decision' => ['chk_back_jobs_scope_decided', ['scope' => 'in_scope']],
]);

it('keeps one visit waiting and one approved at a time, and a reason on a rejection', function (): void {
    $backJob = makeBackJob($this->closed, $this->coordinator, ['scope' => 'in_scope', 'scope_decided_at' => now(), 'handed_off_at' => now()]);
    backJobVisit($backJob, BackJobScheduleStatus::Proposed);
    backJobVisit($backJob, BackJobScheduleStatus::Approved);

    expect(fn () => DB::transaction(fn () => backJobVisit($backJob, BackJobScheduleStatus::Proposed)))->toThrow(QueryException::class, 'back_job_schedules_one_proposed');
    expect(fn () => DB::transaction(fn () => backJobVisit($backJob, BackJobScheduleStatus::Approved)))->toThrow(QueryException::class, 'back_job_schedules_one_approved');
    expect(fn () => DB::transaction(fn () => backJobVisit($backJob, BackJobScheduleStatus::Rejected, ['decision_note' => ' '])))->toThrow(QueryException::class, 'chk_back_job_schedules_rejected_note');
});

it('never changes a back job\'s history', function (): void {
    $backJob = makeBackJob($this->closed, $this->coordinator);
    $entry = app(BackJobRepositoryInterface::class)->recordHistory($backJob, BackJobHistoryTrack::Logged, null, null, $this->coordinator->id, now());

    expect(fn () => DB::transaction(fn () => DB::table('back_job_status_history')->where('id', $entry->id)->update(['note' => 'Rewritten'])))
        ->toThrow(QueryException::class, "A back job's history is never changed.");

    // Who made it may go with their account.
    DB::table('back_job_status_history')->where('id', $entry->id)->update(['changed_by' => null]);

    expect(BackJobStatusHistory::query()->findOrFail($entry->id)->changed_by)->toBeNull();
});

it('gives the open back jobs to the new coordinator when the owner changes it, and leaves the finished ones', function (): void {
    $owner = User::factory()->role(Role::Owner)->create();
    $next = User::factory()->role(Role::ServiceCoordinator)->create();
    $this->closed->forceFill(['coordinator_id' => $this->coordinator->id])->save();
    $open = makeBackJob($this->closed, $this->coordinator);
    $done = makeBackJob($this->closed, $this->coordinator, ['cancelled_at' => now(), 'cancel_reason' => 'Fixed by the client.']);

    $this->actingAs($owner)->post(route('inquiries.coordinator', 'INQ-B1'), ['coordinatorId' => $next->id])->assertRedirect();

    expect($open->refresh()->coordinator_id)->toBe($next->id)
        ->and($done->refresh()->coordinator_id)->toBe($this->coordinator->id)
        ->and($open->history()->where('track', BackJobHistoryTrack::Assignment)->sole()->subject_user_id)->toBe($next->id);
});

it('reads a back job exactly when its inquiry is read', function (): void {
    $sales = User::factory()->role(Role::Sales)->create();
    $backJob = makeBackJob($this->closed, $this->coordinator);
    $otherCoordinator = User::factory()->role(Role::ServiceCoordinator)->create();

    expect(BackJob::query()->visibleTo($otherCoordinator)->whereKey($backJob->id)->exists())->toBeTrue('coordinators read every closed inquiry')
        ->and(BackJob::query()->visibleTo($this->logistics)->whereKey($backJob->id)->exists())->toBeTrue()
        ->and(BackJob::query()->visibleTo($sales)->whereKey($backJob->id)->exists())->toBeFalse('not their inquiry');

    letStaffRead($this->closed, $sales);

    expect(BackJob::query()->visibleTo($sales)->whereKey($backJob->id)->exists())->toBeTrue();
});
