<?php

use App\Enums\BackJobStatus;
use App\Enums\InquiryStatus;
use App\Enums\QuotationApprovalStatus;
use App\Enums\Role;
use App\Models\BackJob;
use App\Models\QuotationApproval;
use App\Models\User;
use App\Models\UserNotification;
use App\Notifications\QuotationAwaitingApprovalNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/*
 * An out-of-scope back job's quotation waits for the owner sales names, as an
 * inquiry's does: until approved, the back job is not quoted, its coordinator
 * is not told and it holds no quotation file. The owner approves it or
 * rejects it with a reason; sales may withdraw it; and it is withdrawn by
 * itself once the back job is cancelled or the client declines.
 */

beforeEach(function (): void {
    seedInquiryCatalog();
    Storage::fake(config('inquiry.disk'));
    Notification::fake();

    $this->client = User::factory()->role(Role::Client)->create();
    $this->sales = User::factory()->role(Role::Sales)->create(['name' => 'Sam Sales']);
    $this->coordinator = User::factory()->role(Role::ServiceCoordinator)->create(['name' => 'Cora Coordinator']);
    $this->owner = User::factory()->role(Role::Owner)->create(['name' => 'Olive Owner']);

    $inquiry = makeInquiry($this->client, attributes: ['reference' => 'INQ-BQ1', 'status' => InquiryStatus::Closed]);
    $inquiry->forceFill(['coordinator_id' => $this->coordinator->id])->save();
    assignInquiry($inquiry, $this->sales);

    $this->actingAs($this->coordinator)->post(route('backlog.store', 'INQ-BQ1'), ['title' => 'New shelf', 'concern' => 'The client wants a shelf added.']);
    $this->backJob = BackJob::query()->sole();
    $this->actingAs($this->sales)->post(route('backlog.scope', $this->backJob->reference), ['scope' => 'out_of_scope'])->assertSessionHasNoErrors();
});

/** Sales quotes (or revises) the back job, naming the owner who approves it when given. */
function quoteBackJob(object $test, string $to = 'quoted', string $total = '900', ?int $approverId = null): TestResponse
{
    return $test->actingAs($test->sales)->post(route('backlog.status', $test->backJob->reference), array_filter([
        'track' => 'sales',
        'to' => $to,
        'note' => 'Shelf quote.',
        'quotedTotal' => $total,
        'files' => ['quotation' => [UploadedFile::fake()->create('shelf.pdf', 20, 'application/pdf')]],
        'approverId' => $approverId,
    ], fn (mixed $value): bool => $value !== null));
}

function backJobApprovalRoute(object $test, string $decision, QuotationApproval $approval): string
{
    return route("backlog.quotation-approvals.{$decision}", ['reference' => $test->backJob->reference, 'approval' => $approval->id]);
}

function pendingBackJobApproval(BackJob $backJob): QuotationApproval
{
    return QuotationApproval::query()->where('back_job_id', $backJob->id)->where('status', 'pending')->sole();
}

it('holds the quotation for the owner: not quoted, no file, the coordinator not told, the owner asked by bell and email', function (): void {
    $toldCoordinator = UserNotification::query()->where('user_id', $this->coordinator->id)->count();
    quoteBackJob($this)->assertSessionHasNoErrors();
    $approval = pendingBackJobApproval($this->backJob);

    expect($this->backJob->refresh()->status)->toBe(BackJobStatus::ForQuotation)
        ->and($this->backJob->quoted_total)->toBeNull()
        ->and($this->backJob->files()->where('document_type', 'quotation')->exists())->toBeFalse()
        ->and($approval->approver_id)->toBe($this->owner->id)
        ->and(UserNotification::query()->where('user_id', $this->coordinator->id)->count())->toBe($toldCoordinator)
        ->and(UserNotification::query()->where('user_id', $this->owner->id)->sole()->body)
        ->toBe("Sam Sales submitted a quotation for back job {$this->backJob->reference} (revision 1, ₱900.00). Approve or reject it.");

    Notification::assertSentTo($this->owner, QuotationAwaitingApprovalNotification::class, fn (QuotationAwaitingApprovalNotification $mail): bool => $mail->toMail($this->owner)->actionUrl === route('backlog.show', $this->backJob->reference));

    // The Backlog shows it waiting, and offers no second quote nor a win.
    $row = collect($this->actingAs($this->sales)->get(route('backlog.index'))->viewData('page')['props']['backJobs']['data'])->sole();
    expect($row['awaitingQuotationApproval'])->toBeTrue()
        ->and($row['salesTargets'])->toBe([]);
    quoteBackJob($this)->assertSessionHasErrors('to');
});

it('quotes the back job once the owner approves: its file, its total, the coordinator told, and sales', function (): void {
    quoteBackJob($this);
    $approval = pendingBackJobApproval($this->backJob);

    $this->actingAs($this->owner)->post(backJobApprovalRoute($this, 'approve', $approval))->assertRedirect()->assertSessionHasNoErrors();

    expect($this->backJob->refresh()->status)->toBe(BackJobStatus::Quoted)
        ->and($this->backJob->quoted_total)->toBe('900.00')
        ->and($this->backJob->quote_revision)->toBe(1)
        ->and($approval->refresh()->back_job_file_id)->toBe($this->backJob->files()->where('document_type', 'quotation')->sole()->id)
        ->and(UserNotification::query()->where('user_id', $this->coordinator->id)->latest('id')->first()->body)->toContain("Sam Sales quoted back job {$this->backJob->reference}")
        ->and(UserNotification::query()->where('user_id', $this->sales->id)->latest('id')->first()->body)->toBe("Olive Owner approved your quotation for back job {$this->backJob->reference}.");
});

it('keeps the back job as it was when the owner rejects, with the reason, and takes a corrected one', function (): void {
    quoteBackJob($this);
    $approval = pendingBackJobApproval($this->backJob);

    $this->actingAs($this->owner)->post(backJobApprovalRoute($this, 'reject', $approval), ['reason' => ''])->assertSessionHasErrors('reason');
    $this->actingAs($this->owner)->post(backJobApprovalRoute($this, 'reject', $approval), ['reason' => 'The labour is missing.'])->assertRedirect()->assertSessionHasNoErrors();

    expect($approval->refresh()->status)->toBe(QuotationApprovalStatus::Rejected)
        ->and($this->backJob->refresh()->status)->toBe(BackJobStatus::ForQuotation)
        ->and(UserNotification::query()->where('user_id', $this->sales->id)->latest('id')->first()->body)
        ->toBe("Olive Owner rejected the quotation for back job {$this->backJob->reference}: The labour is missing. Submit a corrected one.");

    quoteBackJob($this, total: '1100')->assertSessionHasNoErrors();
    expect(pendingBackJobApproval($this->backJob)->quoted_total)->toBe('1100.00');
});

it('lets sales withdraw it, and only the owner sales named decide it', function (): void {
    $other = User::factory()->role(Role::Owner)->create(['name' => 'Bea Owner']);

    quoteBackJob($this)->assertSessionHasErrors('approverId');
    quoteBackJob($this, approverId: $other->id)->assertSessionHasNoErrors();
    $approval = pendingBackJobApproval($this->backJob);

    Notification::assertSentTo($other, QuotationAwaitingApprovalNotification::class);
    Notification::assertNotSentTo($this->owner, QuotationAwaitingApprovalNotification::class);

    $this->actingAs($this->owner)->post(backJobApprovalRoute($this, 'approve', $approval))->assertForbidden();
    $this->actingAs($this->sales)->post(backJobApprovalRoute($this, 'approve', $approval))->assertForbidden();
    $this->actingAs($this->client)->get(backJobApprovalRoute($this, 'file', $approval))->assertForbidden();

    $panel = $this->actingAs($this->owner)->get(route('backlog.show', $this->backJob->reference))->viewData('page')['props']['backJob']['pendingQuotation'];
    expect($panel['approver'])->toBe('Bea Owner')->and($panel['canDecide'])->toBeFalse();

    $this->actingAs($this->sales)->post(backJobApprovalRoute($this, 'withdraw', $approval))->assertRedirect()->assertSessionHasNoErrors();

    expect($approval->refresh()->status)->toBe(QuotationApprovalStatus::Withdrawn)
        ->and(UserNotification::query()->where('user_id', $other->id)->latest('id')->first()->body)->toBe("Sam Sales withdrew the quotation for back job {$this->backJob->reference}.");
});

it('withdraws a waiting quotation when the back job is cancelled', function (): void {
    quoteBackJob($this);
    $approval = pendingBackJobApproval($this->backJob);

    $this->actingAs($this->coordinator)->post(route('backlog.cancel', $this->backJob->reference), ['reason' => 'The client no longer needs it.'])->assertSessionHasNoErrors();

    expect($approval->refresh()->only(['status', 'decision_note']))->toBe(['status' => QuotationApprovalStatus::Withdrawn, 'decision_note' => 'the back job was cancelled.'])
        ->and(UserNotification::query()->where('user_id', $this->owner->id)->pluck('body')->all())
        ->toContain("The quotation for back job {$this->backJob->reference} no longer needs your approval: the back job was cancelled.");

    // Nothing is left to approve.
    $this->actingAs($this->owner)->post(backJobApprovalRoute($this, 'approve', $approval))->assertSessionHasErrors('approval');
});

it('withdraws a waiting revision when sales records that the client declined', function (): void {
    quoteBackJob($this);
    approveSubmittedQuotation($this->backJob->reference, $this->owner);
    quoteBackJob($this, 'revision', '800')->assertSessionHasNoErrors();

    $this->actingAs($this->sales)->post(route('backlog.status', $this->backJob->reference), ['track' => 'sales', 'to' => 'rejected', 'note' => 'The client declined.'])
        ->assertSessionHasNoErrors();

    expect(QuotationApproval::query()->latest('id')->first()->only(['status', 'decision_note']))->toBe(['status' => QuotationApprovalStatus::Withdrawn, 'decision_note' => 'the client declined.'])
        ->and($this->backJob->refresh()->quote_revision)->toBe(1);
});

it('filters an owner\'s Backlog to the quotations awaiting them', function (): void {
    $other = User::factory()->role(Role::Owner)->create();
    quoteBackJob($this, approverId: $this->owner->id);

    $listed = fn (User $owner): array => collect($this->actingAs($owner)->get(route('backlog.index', ['status' => 'awaiting_my_approval']))->viewData('page')['props']['backJobs']['data'])->pluck('reference')->all();
    $options = fn (User $user): array => array_column($this->actingAs($user)->get(route('backlog.index'))->viewData('page')['props']['statusOptions'], 'value');

    expect($listed($this->owner))->toBe([$this->backJob->reference])
        ->and($listed($other))->toBe([])
        ->and($options($this->owner))->toContain('awaiting_my_approval')
        ->and($options($this->sales))->not->toContain('awaiting_my_approval');
});

it('takes a back job off sales\' Needs my action while its quotation waits for the owner', function (): void {
    $waiting = fn (): array => collect($this->actingAs($this->sales)->get(route('backlog.index', ['status' => 'mine']))->viewData('page')['props']['backJobs']['data'])->pluck('reference')->all();

    expect($waiting())->toBe([$this->backJob->reference]);

    quoteBackJob($this)->assertSessionHasNoErrors();
    expect($waiting())->toBe([]);

    // Rejected, it is sales' again.
    $this->actingAs($this->owner)->post(backJobApprovalRoute($this, 'reject', pendingBackJobApproval($this->backJob)), ['reason' => 'Add the labour.']);
    expect($waiting())->toBe([$this->backJob->reference]);
});
