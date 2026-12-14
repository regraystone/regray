<?php

use App\Enums\InquiryStatus;
use App\Enums\MessageType;
use App\Enums\QuotationApprovalStatus;
use App\Enums\Role;
use App\Enums\SalesStatus;
use App\Models\BackJob;
use App\Models\Inquiry;
use App\Models\Message;
use App\Models\QuotationApproval;
use App\Models\QuotationLetter;
use App\Models\User;
use App\Models\UserNotification;
use App\Notifications\InquiryStatusUpdatedNotification;
use App\Notifications\QuotationAwaitingApprovalNotification;
use App\Notifications\QuotationRejectedNotification;
use App\Repositories\Contracts\OverviewRepositoryInterface;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/*
 * Every quotation sales submits, quoted or a revision, waits for the owner's
 * approval before it reaches the client: until then the status does not move,
 * the thread gets no card, the client is told nothing and their page shows
 * nothing. The owner approves it (and it goes out as before) or rejects it
 * with a reason (and sales submits a corrected one); sales may withdraw it.
 */

beforeEach(function (): void {
    seedInquiryCatalog();
    Storage::fake(config('inquiry.disk'));
    Notification::fake();

    $this->client = inquiryClient();
    $this->sales = User::factory()->role(Role::Sales)->create(['name' => 'Sam Sales']);
    $this->owner = User::factory()->role(Role::Owner)->create(['name' => 'Olive Owner']);
    $this->inquiry = makeInquiry($this->client, attributes: ['reference' => 'INQ-A1', 'status' => InquiryStatus::Negotiation]);
    letStaffRead($this->inquiry, $this->sales);
    $this->thread = supportThreadFor($this->client);
});

/** Sales submits a quotation (`quoted`) or a revision for INQ-A1. */
function submitQuotationFor(User $sales, string $to = 'quoted', string $total = '1500.00', string $file = 'quote.pdf', ?int $approverId = null, string $reference = 'INQ-A1'): TestResponse
{
    return test()->actingAs($sales)->postJson(route('inquiries.status', $reference), array_filter([
        'track' => 'sales',
        'to' => $to,
        'note' => 'Prices as discussed.',
        'quotedTotal' => $total,
        'files' => ['quotation' => [UploadedFile::fake()->create($file, 20, 'application/pdf')]],
        'approverId' => $approverId,
    ], fn (mixed $value): bool => $value !== null));
}

function pendingApprovalOf(Inquiry $inquiry): QuotationApproval
{
    return QuotationApproval::query()->where('inquiry_id', $inquiry->id)->where('status', 'pending')->sole();
}

function approvalRoute(string $decision, QuotationApproval $approval, string $reference = 'INQ-A1'): string
{
    return route("inquiries.quotation-approvals.{$decision}", ['reference' => $reference, 'approval' => $approval->id]);
}

it('holds a submitted quotation for the owner: no status move, no card, nothing for the client', function (): void {
    submitQuotationFor($this->sales)->assertRedirect()->assertSessionHasNoErrors();

    $inquiry = $this->inquiry->refresh();
    $approval = pendingApprovalOf($inquiry);

    expect($inquiry->sales_status)->toBe(SalesStatus::Negotiation)
        ->and($inquiry->quote_revision)->toBeNull()
        ->and($inquiry->files()->count())->toBe(0)
        ->and($inquiry->statusHistory()->where('track', 'sales')->where('to_status', 'quoted')->exists())->toBeFalse()
        ->and($approval->to_status)->toBe(SalesStatus::Quoted)
        ->and($approval->quoted_total)->toBe('1500.00')
        ->and($approval->requested_by)->toBe($this->sales->id)
        ->and(Storage::disk(config('inquiry.disk'))->exists($approval->path))->toBeTrue()
        ->and(Message::query()->where('conversation_id', $this->thread->id)->exists())->toBeFalse()
        ->and(UserNotification::query()->where('user_id', $this->client->id)->exists())->toBeFalse()
        ->and(UserNotification::query()->where('user_id', $this->owner->id)->sole()->body)
        ->toBe('Sam Sales submitted a quotation for inquiry INQ-A1 (revision 1, ₱1,500.00). Approve or reject it.');

    Notification::assertNothingSentTo($this->client);

    $clientPage = $this->actingAs($this->client)->get(route('quote.show', 'INQ-A1'))->viewData('page')['props']['inquiry'];

    expect($clientPage['documents'])->toBe([])
        ->and($clientPage['pendingQuotation'])->toBeNull()
        ->and(json_encode($clientPage))->not->toContain('quote.pdf');
});

it('shows the waiting quotation to the owner and sales, with what each may do, and its PDF', function (): void {
    submitQuotationFor($this->sales);
    $approval = pendingApprovalOf($this->inquiry);

    $forOwner = $this->actingAs($this->owner)->get(route('inquiry.show', 'INQ-A1'))->viewData('page')['props']['inquiry']['pendingQuotation'];
    $forSales = $this->actingAs($this->sales)->get(route('inquiry.show', 'INQ-A1'))->viewData('page')['props']['inquiry']['pendingQuotation'];

    expect($forOwner)->toMatchArray([
        'id' => $approval->id,
        'toStatus' => 'quoted',
        'revision' => 1,
        'quotedTotal' => '1500.00',
        'note' => 'Prices as discussed.',
        'requestedBy' => 'Sam Sales',
        'canDecide' => true,
        'canWithdraw' => false,
    ])
        ->and($forOwner['file']['name'])->toBe('quote.pdf')
        ->and($forSales['canDecide'])->toBeFalse()
        ->and($forSales['canWithdraw'])->toBeTrue();

    $this->actingAs($this->owner)->get($forOwner['file']['url'])->assertOk()->assertHeader('Content-Type', 'application/pdf');
    $this->actingAs($this->client)->get(approvalRoute('file', $approval))->assertForbidden();

    // The list says it waits, and holds back another quote and the win.
    $row = collect($this->actingAs($this->sales)->get(route('inquiry.index'))->viewData('page')['props']['inquiries']['data'])->firstWhere('reference', 'INQ-A1');

    expect($row['awaitingQuotationApproval'])->toBeTrue();
});

it('refuses a second quotation, or the win, while one waits', function (): void {
    submitQuotationFor($this->sales);

    submitQuotationFor($this->sales, 'quoted', '1400.00', 'other.pdf')
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['to' => 'A quotation is waiting for the owner\'s approval: wait for the decision, or withdraw it first.']);

    expect(QuotationApproval::query()->count())->toBe(1);
});

it('sends the quotation once the owner approves it: the move by sales, both cards, and the client told', function (): void {
    submitQuotationFor($this->sales);
    $approval = pendingApprovalOf($this->inquiry);

    $this->actingAs($this->owner)->post(approvalRoute('approve', $approval))->assertRedirect()->assertSessionHasNoErrors();

    $inquiry = $this->inquiry->refresh();
    $history = $inquiry->statusHistory()->where('track', 'sales')->where('to_status', 'quoted')->sole();
    $file = $inquiry->files()->sole();

    expect($inquiry->sales_status)->toBe(SalesStatus::Quoted)
        ->and($inquiry->quote_revision)->toBe(1)
        ->and($inquiry->quoted_total)->toBe('1500.00')
        ->and($history->changed_by)->toBe($this->sales->id)
        ->and($history->note)->toBe('Prices as discussed.')
        ->and($file->status_history_id)->toBe($history->id)
        ->and($file->revision)->toBe(1)
        ->and($file->path)->toBe($approval->path)
        ->and($file->uploaded_by)->toBe($this->sales->id)
        ->and($approval->refresh()->status)->toBe(QuotationApprovalStatus::Approved)
        ->and($approval->decided_by)->toBe($this->owner->id)
        ->and($approval->inquiry_file_id)->toBe($file->id)
        ->and(Message::query()->where('conversation_id', $this->thread->id)->orderBy('id')->pluck('type')->map(fn (MessageType $type) => $type->value)->all())
        ->toBe([MessageType::InquiryCard->value, MessageType::QuotationCard->value])
        ->and(UserNotification::query()->where('user_id', $this->sales->id)->latest('id')->first()->body)
        ->toBe('Olive Owner approved your quotation for inquiry INQ-A1. It has gone to the client.')
        ->and(UserNotification::query()->where('user_id', $this->client->id)->sole()->body)->toStartWith('Your inquiry INQ-A1 is now');

    Notification::assertSentTo($this->client, InquiryStatusUpdatedNotification::class);

    $clientPage = $this->actingAs($this->client)->get(route('quote.show', 'INQ-A1'))->viewData('page')['props']['inquiry'];

    expect(array_column($clientPage['documents'], 'revision'))->toBe([1]);
});

it('keeps the status when the owner rejects, with a reason sales is told, and takes a corrected one after', function (): void {
    submitQuotationFor($this->sales);
    $approval = pendingApprovalOf($this->inquiry);

    $this->actingAs($this->owner)->postJson(approvalRoute('reject', $approval), ['reason' => ''])
        ->assertUnprocessable()
        ->assertJsonValidationErrors('reason');

    $this->actingAs($this->owner)->post(approvalRoute('reject', $approval), ['reason' => 'The tiles are priced too low.'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($this->inquiry->refresh()->sales_status)->toBe(SalesStatus::Negotiation)
        ->and($this->inquiry->files()->count())->toBe(0)
        ->and($approval->refresh()->status)->toBe(QuotationApprovalStatus::Rejected)
        ->and($approval->decision_note)->toBe('The tiles are priced too low.')
        ->and(UserNotification::query()->where('user_id', $this->sales->id)->latest('id')->first()->body)
        ->toBe('Olive Owner rejected the quotation for inquiry INQ-A1: The tiles are priced too low. Submit a corrected one.')
        ->and(Message::query()->where('conversation_id', $this->thread->id)->exists())->toBeFalse();

    submitQuotationFor($this->sales, 'quoted', '1800.00', 'quote-fixed.pdf')->assertRedirect()->assertSessionHasNoErrors();

    expect(pendingApprovalOf($this->inquiry)->quoted_total)->toBe('1800.00');

    // Staff read both on the activity log; the client reads neither.
    $staffHistory = $this->actingAs($this->owner)->get(route('inquiry.show', 'INQ-A1'))->viewData('page')['props']['inquiry']['history'];
    $clientHistory = $this->actingAs($this->client)->get(route('quote.show', 'INQ-A1'))->viewData('page')['props']['inquiry']['history'];

    expect(collect($staffHistory)->where('track', 'quotation')->pluck('status')->all())->toBe(['submitted', 'rejected', 'submitted'])
        ->and(collect($clientHistory)->where('track', 'quotation')->all())->toBe([]);
});

it('lets sales withdraw a waiting quotation, and only the owner decide one', function (): void {
    submitQuotationFor($this->sales);
    $approval = pendingApprovalOf($this->inquiry);

    $this->actingAs($this->sales)->post(approvalRoute('approve', $approval))->assertForbidden();
    $this->actingAs($this->client)->post(approvalRoute('approve', $approval))->assertForbidden();
    $this->actingAs($this->owner)->post(approvalRoute('withdraw', $approval))->assertForbidden();

    $this->actingAs($this->sales)->post(approvalRoute('withdraw', $approval))->assertRedirect()->assertSessionHasNoErrors();

    expect($approval->refresh()->status)->toBe(QuotationApprovalStatus::Withdrawn)
        ->and($this->inquiry->refresh()->sales_status)->toBe(SalesStatus::Negotiation);

    // Decided already: nothing more to do with it.
    $this->actingAs($this->owner)->postJson(approvalRoute('approve', $approval))
        ->assertUnprocessable()
        ->assertJsonValidationErrors('approval');
});

it('refuses to approve a quotation once the inquiry has moved on', function (): void {
    submitQuotationFor($this->sales);
    $approval = pendingApprovalOf($this->inquiry);
    $this->inquiry->forceFill(['sales_status' => SalesStatus::Rejected])->save();

    $this->actingAs($this->owner)->postJson(approvalRoute('approve', $approval))
        ->assertUnprocessable()
        ->assertJsonValidationErrors(['approval' => 'INQ-A1 has moved on since this quotation was submitted: reject it instead.']);

    expect($approval->refresh()->status)->toBe(QuotationApprovalStatus::Pending);
});

it('approves at once a quotation submitted by someone who may approve it', function (): void {
    $admin = User::factory()->role(Role::Admin)->create();

    submitQuotationFor($admin)->assertRedirect()->assertSessionHasNoErrors();

    expect($this->inquiry->refresh()->sales_status)->toBe(SalesStatus::Quoted)
        ->and(QuotationApproval::query()->sole()->status)->toBe(QuotationApprovalStatus::Approved);
});

it('holds an out-of-scope back job\'s quotation for the owner too', function (): void {
    $coordinator = User::factory()->role(Role::ServiceCoordinator)->create();
    $inquiry = makeInquiry($this->client, attributes: ['reference' => 'INQ-B1', 'status' => InquiryStatus::Closed]);
    $inquiry->forceFill(['coordinator_id' => $coordinator->id])->save();
    assignInquiry($inquiry, $this->sales);
    $this->actingAs($coordinator)->post(route('backlog.store', 'INQ-B1'), ['title' => 'New shelf', 'concern' => 'The client wants a shelf added.']);
    $backJob = BackJob::query()->sole();
    $this->actingAs($this->sales)->post(route('backlog.scope', $backJob->reference), ['scope' => 'out_of_scope'])->assertSessionHasNoErrors();

    $this->actingAs($this->sales)->post(route('backlog.status', $backJob->reference), [
        'track' => 'sales',
        'to' => 'quoted',
        'note' => 'Shelf quote.',
        'quotedTotal' => '900',
        'files' => ['quotation' => [UploadedFile::fake()->create('shelf.pdf', 20, 'application/pdf')]],
    ])->assertSessionHasNoErrors();

    $approval = QuotationApproval::query()->where('back_job_id', $backJob->id)->sole();

    expect($backJob->refresh()->sales_status)->toBeNull()
        ->and($backJob->files()->where('document_type', 'quotation')->exists())->toBeFalse();

    $page = $this->actingAs($this->owner)->get(route('backlog.show', $backJob->reference))->viewData('page')['props']['backJob'];

    expect($page['pendingQuotation']['canDecide'])->toBeTrue()
        ->and($page['awaitingQuotationApproval'])->toBeTrue()
        ->and($page['salesTargets'])->not->toContain('quoted')->not->toContain('won');

    $this->actingAs($this->owner)
        ->post(route('backlog.quotation-approvals.approve', ['reference' => $backJob->reference, 'approval' => $approval->id]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($backJob->refresh()->sales_status)->toBe(SalesStatus::Quoted)
        ->and($backJob->quote_revision)->toBe(1)
        ->and($backJob->quoted_total)->toBe('900.00')
        ->and($backJob->files()->where('document_type', 'quotation')->sole()->path)->toBe($approval->path)
        ->and(UserNotification::query()->where('user_id', $coordinator->id)->latest('id')->first()->body)->toBe('Sam Sales quoted back job '.$backJob->reference.' at ₱900.00.');
});

it('lists the quotations waiting on the owner\'s Overview, each linked to its page', function (): void {
    submitQuotationFor($this->sales);

    $sections = $this->actingAs($this->owner)->get(route('insight.index'))->viewData('page')['props']['sections'];
    $task = collect(collect($sections)->firstWhere('kind', 'team')['tasks'])->firstWhere('key', 'quotations');

    expect($task['count'])->toBe(1)
        ->and($task['items'][0]['title'])->toStartWith('INQ-A1')
        ->and($task['items'][0]['detail'])->toBe('₱1,500.00 · by Sam Sales')
        ->and($task['items'][0]['url'])->toBe(route('inquiry.show', 'INQ-A1'));
});

it('asks the owner sales names: only they are told, in the bell and by email, and only they (or the admin) decide', function (): void {
    $other = User::factory()->role(Role::Owner)->create(['name' => 'Bea Owner']);

    // With two owners, sales says which.
    submitQuotationFor($this->sales)->assertJsonValidationErrors(['approverId' => 'Choose the owner who approves this quotation.']);
    submitQuotationFor($this->sales, approverId: $this->sales->id)->assertJsonValidationErrors(['approverId' => 'Choose one of the studio\'s owners.']);
    expect(QuotationApproval::query()->exists())->toBeFalse();

    submitQuotationFor($this->sales, approverId: $other->id)->assertRedirect()->assertSessionHasNoErrors();
    $approval = pendingApprovalOf($this->inquiry);

    expect($approval->approver_id)->toBe($other->id)
        ->and(UserNotification::query()->where('user_id', $other->id)->sole()->body)->toBe('Sam Sales submitted a quotation for inquiry INQ-A1 (revision 1, ₱1,500.00). Approve or reject it.')
        ->and(UserNotification::query()->where('user_id', $this->owner->id)->exists())->toBeFalse();

    Notification::assertSentTo($other, QuotationAwaitingApprovalNotification::class, function (QuotationAwaitingApprovalNotification $mail) use ($other): bool {
        $message = $mail->toMail($other);

        return $message->subject === 'Quotation to approve: INQ-A1'
            && $message->actionUrl === route('inquiry.show', 'INQ-A1')
            && in_array('Quoted total: ₱1,500.00', $message->introLines, true);
    });
    Notification::assertNotSentTo($this->owner, QuotationAwaitingApprovalNotification::class);

    // The other owner sees it, and who it waits for, but may not decide it.
    $panel = $this->actingAs($this->owner)->get(route('inquiry.show', 'INQ-A1'))->viewData('page')['props']['inquiry']['pendingQuotation'];
    expect($panel['approver'])->toBe('Bea Owner')
        ->and($panel['canDecide'])->toBeFalse();
    $this->actingAs($this->owner)->post(approvalRoute('approve', $approval))->assertForbidden();

    // The admin may, as with every permission.
    $admin = User::factory()->role(Role::Admin)->create();
    $this->actingAs($admin)->post(approvalRoute('approve', $approval))->assertRedirect()->assertSessionHasNoErrors();
    expect($approval->refresh()->status)->toBe(QuotationApprovalStatus::Approved);
});

it('asks the studio\'s one owner when sales names none', function (): void {
    submitQuotationFor($this->sales)->assertRedirect()->assertSessionHasNoErrors();

    expect(pendingApprovalOf($this->inquiry)->approver_id)->toBe($this->owner->id);
    Notification::assertSentTo($this->owner, QuotationAwaitingApprovalNotification::class);

    // The dialog lists the owners for sales, and asks the owner nothing.
    expect($this->actingAs($this->sales)->get(route('inquiry.index'))->viewData('page')['props']['quotationApprovers'])
        ->toBe([['id' => $this->owner->id, 'name' => 'Olive Owner']])
        ->and($this->actingAs($this->owner)->get(route('inquiry.index'))->viewData('page')['props']['quotationApprovers'])->toBeNull();
});

it('withdraws a waiting quotation when the client cancels the inquiry, and tells the owner', function (): void {
    submitQuotationFor($this->sales)->assertRedirect();

    $this->actingAs($this->client)->patch(route('quote.cancel', 'INQ-A1'))->assertRedirect()->assertSessionHasNoErrors();
    $approval = QuotationApproval::query()->sole();

    expect($approval->status)->toBe(QuotationApprovalStatus::Withdrawn)
        ->and($approval->decision_note)->toBe('the client cancelled the inquiry.')
        ->and($this->inquiry->refresh()->awaitingQuotationApproval())->toBeFalse()
        ->and(UserNotification::query()->where('user_id', $this->owner->id)->pluck('body')->all())
        ->toContain('The quotation for inquiry INQ-A1 no longer needs your approval: the client cancelled the inquiry.');
});

it('withdraws a waiting quotation when sales records that the client declined', function (): void {
    submitQuotationFor($this->sales)->assertRedirect();

    $this->actingAs($this->sales)->postJson(route('inquiries.status', 'INQ-A1'), ['track' => 'sales', 'to' => 'rejected', 'note' => 'The client went elsewhere.'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect(QuotationApproval::query()->sole()->only(['status', 'decision_note']))->toBe(['status' => QuotationApprovalStatus::Withdrawn, 'decision_note' => 'the client declined.'])
        ->and($this->inquiry->refresh()->sales_status)->toBe(SalesStatus::Rejected);
});

it('filters an owner\'s Inquiry list to the quotations awaiting them, and counts only those on their Overview', function (): void {
    $other = User::factory()->role(Role::Owner)->create(['name' => 'Bea Owner']);
    $second = makeInquiry($this->client, attributes: ['reference' => 'INQ-A2', 'status' => InquiryStatus::Negotiation]);
    letStaffRead($second, $this->sales);

    submitQuotationFor($this->sales, approverId: $this->owner->id)->assertRedirect();
    submitQuotationFor($this->sales, approverId: $other->id, reference: 'INQ-A2')->assertRedirect();

    $listed = fn (User $owner): array => collect($this->actingAs($owner)->get(route('inquiry.index', ['status' => 'awaiting_my_approval']))->viewData('page')['props']['inquiries']['data'])->pluck('reference')->all();
    $task = fn (User $owner): array => collect(collect($this->actingAs($owner)->get(route('insight.index'))->viewData('page')['props']['sections'])->firstWhere('kind', 'team')['tasks'])->firstWhere('key', 'quotations');

    expect($listed($this->owner))->toBe(['INQ-A1'])
        ->and($listed($other))->toBe(['INQ-A2'])
        ->and($task($this->owner)['count'])->toBe(1)
        ->and($task($this->owner)['label'])->toBe('Quotations awaiting your approval')
        ->and($task($this->owner)['url'])->toBe(route('inquiry.index', ['status' => 'awaiting_my_approval']))
        // The admin's Overview counts every one.
        ->and($task(User::factory()->role(Role::Admin)->create())['count'])->toBe(2);

    // Sales has no such filter: it is no filter for them.
    expect(collect($this->actingAs($this->sales)->get(route('inquiry.index', ['status' => 'awaiting_my_approval']))->viewData('page')['props']['inquiries']['data'])->pluck('reference')->sort()->values()->all())
        ->toBe(['INQ-A1', 'INQ-A2']);
});

it('asks the owner on the inquiry\'s quotation letter unless sales picks another, and the dialog starts on them', function (): void {
    $other = User::factory()->role(Role::Owner)->create(['name' => 'Bea Owner']);
    $letter = new QuotationLetter;
    $letter->forceFill([
        'inquiry_id' => $this->inquiry->id, 'to_name' => 'Client', 'first_name' => 'Client', 'subject' => 'Quotation',
        'letter_date' => '2026-12-11', 'location' => 'Makati', 'opening_message' => 'Hello.', 'version' => 1, 'owner_id' => $other->id,
    ])->save();

    $row = collect($this->actingAs($this->sales)->get(route('inquiry.index'))->viewData('page')['props']['inquiries']['data'])->firstWhere('reference', 'INQ-A1');
    expect($row['quotationOwnerId'])->toBe($other->id);

    // Two owners and none named: the letter's.
    submitQuotationFor($this->sales)->assertRedirect()->assertSessionHasNoErrors();
    expect(pendingApprovalOf($this->inquiry)->approver_id)->toBe($other->id);

    // Sales may still pick another.
    $this->actingAs($this->sales)->post(approvalRoute('withdraw', pendingApprovalOf($this->inquiry)));
    submitQuotationFor($this->sales, approverId: $this->owner->id)->assertRedirect();
    expect(pendingApprovalOf($this->inquiry)->approver_id)->toBe($this->owner->id);
});

it('tells the sales handlers and the named owner when the admin approves for them, and emails the reason of a rejection', function (): void {
    submitQuotationFor($this->sales)->assertRedirect();
    $admin = User::factory()->role(Role::Admin)->create(['name' => 'Ada Admin']);
    $this->actingAs($admin)->post(approvalRoute('approve', pendingApprovalOf($this->inquiry)))->assertRedirect()->assertSessionHasNoErrors();

    expect(UserNotification::query()->where('user_id', $this->sales->id)->latest('id')->first()->body)->toBe('Ada Admin approved your quotation for inquiry INQ-A1. It has gone to the client.')
        ->and(UserNotification::query()->where('user_id', $this->owner->id)->pluck('body')->all())->toContain('Ada Admin approved the quotation for inquiry INQ-A1. It has gone to the client.');

    submitQuotationFor($this->sales, 'revision', '1400.00')->assertRedirect();
    $this->actingAs($this->owner)->post(approvalRoute('reject', pendingApprovalOf($this->inquiry)), ['reason' => 'Add the delivery.'])->assertRedirect();

    Notification::assertSentTo($this->sales, QuotationRejectedNotification::class, function (QuotationRejectedNotification $mail): bool {
        $message = $mail->toMail($this->sales);

        return $message->subject === 'Quotation rejected: INQ-A1' && in_array('Reason: Add the delivery.', $message->introLines, true);
    });
});

it('hands the quotations waiting on an owner to every owner once they are turned off, archived or no longer an owner', function (): void {
    $other = User::factory()->role(Role::Owner)->create(['name' => 'Bea Owner']);
    $admin = User::factory()->role(Role::Admin)->create();
    submitQuotationFor($this->sales, approverId: $this->owner->id)->assertRedirect();
    $approval = pendingApprovalOf($this->inquiry);

    $this->actingAs($admin)->patch(route('accounts.status', $this->owner->id), ['active' => false])->assertSessionHasNoErrors();

    expect($approval->refresh()->approver_id)->toBeNull()
        ->and(UserNotification::query()->where('user_id', $other->id)->latest('id')->first()->body)->toBe('Olive Owner can no longer approve the quotation for inquiry INQ-A1: any owner may approve or reject it now.')
        ->and(UserNotification::query()->where('user_id', $this->sales->id)->latest('id')->first()->body)->toBe('Olive Owner can no longer approve your quotation for inquiry INQ-A1: it now waits for any owner.');
    Notification::assertSentTo($other, QuotationAwaitingApprovalNotification::class);

    // Any owner decides it now.
    $this->actingAs($other)->post(approvalRoute('approve', $approval))->assertRedirect()->assertSessionHasNoErrors();

    // Archived, or given another role: the same.
    foreach (['archive' => fn (User $owner) => $this->actingAs($admin)->post(route('accounts.archive', $owner->id)),
        'role' => fn (User $owner) => $this->actingAs($admin)->put(route('accounts.update', $owner->id), ['name' => $owner->name, 'email' => $owner->email, 'role' => 'sales'])] as $how => $leave) {
        $owner = User::factory()->role(Role::Owner)->create();
        submitQuotationFor($this->sales, 'revision', '1300.00', approverId: $owner->id)->assertRedirect();
        $leave($owner)->assertSessionHasNoErrors();

        expect(pendingApprovalOf($this->inquiry)->approver_id)->toBeNull($how);
        $this->actingAs($other)->post(approvalRoute('approve', pendingApprovalOf($this->inquiry)))->assertSessionHasNoErrors();
    }
});

it('counts a quote as unanswered only once the client has it, not while its revision waits for the owner', function (): void {
    $this->inquiry->forceFill(['sales_status' => SalesStatus::Quoted, 'quote_revision' => 1, 'quoted_total' => '1500.00', 'sales_status_changed_at' => now()->subDays(10)])->save();
    $stale = fn (): int => app(OverviewRepositoryInterface::class)->staleQuotes($this->sales, now()->toImmutable(), 5)[0];

    expect($stale())->toBe(1);

    submitQuotationFor($this->sales, 'revision', '1400.00')->assertRedirect()->assertSessionHasNoErrors();
    expect($stale())->toBe(0);
});
