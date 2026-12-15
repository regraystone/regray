<?php

use App\Enums\BackJobDocumentType;
use App\Enums\BackJobStatus;
use App\Enums\InquiryStatus;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Models\BackJob;
use App\Models\User;
use App\Models\UserNotification;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;

/*
 * Release 2: the out-of-scope route. Sales quotes the back job (and revises
 * it), the client approves it, accounting bills it and records the payments,
 * and once paid the coordinator gives it to logistics.
 */

beforeEach(function (): void {
    seedInquiryCatalog();
    Storage::fake(config('inquiry.disk'));

    $this->client = User::factory()->role(Role::Client)->create();
    $this->sales = User::factory()->role(Role::Sales)->create();
    $this->coordinator = User::factory()->role(Role::ServiceCoordinator)->create();
    $this->accounting = User::factory()->role(Role::Accounting)->create();
    $this->logistics = User::factory()->role(Role::Logistics)->create();

    $inquiry = makeInquiry($this->client, attributes: ['reference' => 'INQ-O1', 'status' => InquiryStatus::Closed]);
    $inquiry->forceFill(['coordinator_id' => $this->coordinator->id])->save();
    assignInquiry($inquiry, $this->sales);

    $this->actingAs($this->coordinator)->post(route('backlog.store', 'INQ-O1'), ['title' => 'New shelf', 'concern' => 'The client wants a shelf added.']);
    $this->backJob = BackJob::query()->sole();
    $this->actingAs($this->sales)->post(route('backlog.scope', $this->backJob->reference), ['scope' => 'out_of_scope'])->assertSessionHasNoErrors();
});

/** A move through the status route, with its PDFs and amount. */
function backJobMove(object $test, User $by, string $track, string $to, array $files = [], array $extra = []): TestResponse
{
    return $test->actingAs($by)->post(route('backlog.status', $test->backJob->reference), [
        'track' => $track,
        'to' => $to,
        'note' => "Test: {$to}.",
        'files' => array_map(fn (array $names) => array_map(fn (string $name) => UploadedFile::fake()->create($name, 20, 'application/pdf'), $names), $files),
        ...$extra,
    ]);
}

it('quotes, revises, wins, bills and takes payments, then goes to logistics', function (): void {
    expect($this->backJob->refresh()->status)->toBe(BackJobStatus::ForQuotation);

    // A quote needs its PDF and its total.
    backJobMove($this, $this->sales, 'sales', 'quoted', extra: ['quotedTotal' => '1500'])->assertSessionHasErrors('files.quotation');
    backJobMove($this, $this->sales, 'sales', 'quoted', ['quotation' => ['q1.pdf']])->assertSessionHasErrors('quotedTotal');
    backJobMove($this, $this->sales, 'sales', 'quoted', ['quotation' => ['q1.pdf']], ['quotedTotal' => '1500'])->assertSessionHasNoErrors();
    // Each quote waits for the owner's approval.
    approveSubmittedQuotation($this->backJob->reference);
    backJobMove($this, $this->sales, 'sales', 'revision', ['quotation' => ['q2.pdf']], ['quotedTotal' => '1400'])->assertSessionHasNoErrors();
    approveSubmittedQuotation($this->backJob->reference);
    expect($this->backJob->refresh()->status)->toBe(BackJobStatus::Revision)
        ->and($this->backJob->quote_revision)->toBe(2)
        ->and($this->backJob->quoted_total)->toBe('1400.00')
        ->and($this->backJob->files()->where('document_type', BackJobDocumentType::Quotation)->pluck('revision')->sort()->values()->all())->toBe([1, 2]);

    // Accounting may not move sales; won tells accounting.
    backJobMove($this, $this->accounting, 'sales', 'won')->assertForbidden();
    // Won, as for an inquiry, takes the job order.
    backJobMove($this, $this->sales, 'sales', 'won')->assertSessionHasErrors(['files.job_order' => 'Attach the job order.']);
    backJobMove($this, $this->sales, 'sales', 'won', ['job_order' => ['jo.pdf']])->assertSessionHasNoErrors();
    expect($this->backJob->refresh()->status)->toBe(BackJobStatus::AwaitingPayment)
        ->and(UserNotification::query()->where('user_id', $this->accounting->id)->exists())->toBeTrue();

    // Not ready for logistics until paid.
    $this->actingAs($this->coordinator)->post(route('backlog.hand-off', $this->backJob->reference))->assertSessionHasErrors('backJob');

    backJobMove($this, $this->accounting, 'payment', 'awaiting', ['billing_statement' => ['bill.pdf']], ['contractTotal' => '1400'])->assertSessionHasNoErrors();
    $paid = ['receipt' => ['r1.pdf', 'r2.pdf'], 'invoice' => ['inv.pdf']];
    backJobMove($this, $this->accounting, 'payment', 'partial', $paid, ['amountReceived' => '1400', 'paymentMethod' => 'cash'])->assertSessionHasErrors('amountReceived');
    // How it was paid is asked for, and only the ways accounting records by hand.
    backJobMove($this, $this->accounting, 'payment', 'partial', $paid, ['amountReceived' => '400'])->assertSessionHasErrors(['paymentMethod' => 'Choose how the payment was made.']);
    backJobMove($this, $this->accounting, 'payment', 'partial', $paid, ['amountReceived' => '400', 'paymentMethod' => 'online'])->assertSessionHasErrors(['paymentMethod' => 'Choose cash, bank transfer or check.']);
    backJobMove($this, $this->accounting, 'payment', 'partial', $paid, ['amountReceived' => '400', 'paymentMethod' => 'cash'])->assertSessionHasNoErrors();
    expect($this->backJob->refresh()->status)->toBe(BackJobStatus::ForLogistics);

    // Cancelling is closed once money is in.
    $this->actingAs($this->coordinator)->post(route('backlog.cancel', $this->backJob->reference), ['reason' => 'No.'])->assertSessionHasErrors('backJob');

    backJobMove($this, $this->accounting, 'payment', 'fully_paid', $paid, ['amountReceived' => '900', 'paymentMethod' => 'check'])->assertSessionHasErrors('amountReceived');
    backJobMove($this, $this->accounting, 'payment', 'fully_paid', $paid, ['amountReceived' => '1000', 'paymentMethod' => 'bank_transfer'])->assertSessionHasNoErrors();
    expect($this->backJob->refresh()->payment_status?->value)->toBe('fully_paid')
        ->and($this->backJob->payments()->sum('amount'))->toEqual(1400)
        ->and($this->backJob->payments()->pluck('method')->all())->toBe([PaymentMethod::Cash, PaymentMethod::BankTransfer]);

    $this->actingAs($this->coordinator)->post(route('backlog.hand-off', $this->backJob->reference))->assertSessionHasNoErrors();
    expect($this->backJob->refresh()->status)->toBe(BackJobStatus::WithLogistics);

    $this->actingAs($this->coordinator)->get(route('backlog.show', $this->backJob->reference))
        ->assertInertia(fn ($page) => $page->has('backJob.payments', 2)
            ->has('backJob.documents', 10)
            ->where('backJob.paidTotal', '1400.00'));

    // The inquiry's Documents & payments tab reads them too.
    $this->actingAs($this->accounting)->get(route('inquiry.show', 'INQ-O1'))
        ->assertInertia(fn ($page) => $page->has('backJobs.0.payments', 2)
            ->has('backJobs.0.documents', 10));
});

it('ends a back job the client declined', function (): void {
    backJobMove($this, $this->sales, 'sales', 'quoted', ['quotation' => ['q1.pdf']], ['quotedTotal' => '1500'])->assertSessionHasNoErrors();
    approveSubmittedQuotation($this->backJob->reference);
    backJobMove($this, $this->sales, 'sales', 'rejected')->assertSessionHasNoErrors();

    expect($this->backJob->refresh()->status)->toBe(BackJobStatus::Declined);
    backJobMove($this, $this->sales, 'sales', 'revision', ['quotation' => ['q2.pdf']], ['quotedTotal' => '1200'])->assertSessionHasErrors('to');
});

it('refuses a payment before the quotation is won, and a quote in scope', function (): void {
    backJobMove($this, $this->accounting, 'payment', 'awaiting', ['billing_statement' => ['bill.pdf']], ['contractTotal' => '1400'])->assertSessionHasErrors('to');
    backJobMove($this, $this->sales, 'sales', 'quoted', ['quotation' => ['q1.pdf'], 'invoice' => ['x.pdf']], ['quotedTotal' => '1500'])->assertSessionHasErrors('files');
});

it('shows accounting only the out-of-scope back jobs', function (): void {
    $this->actingAs($this->coordinator)->post(route('backlog.store', 'INQ-O1'), ['title' => 'Loose tile', 'concern' => 'A tile by the door is loose.']);
    $this->actingAs($this->coordinator)->post(route('backlog.store', 'INQ-O1'), ['title' => 'Grout', 'concern' => 'Grout lifting by the window.']);
    $inScope = BackJob::query()->where('title', 'Loose tile')->sole();
    $undecided = BackJob::query()->where('title', 'Grout')->sole();
    $this->actingAs($this->sales)->post(route('backlog.scope', $inScope->reference), ['scope' => 'in_scope'])->assertSessionHasNoErrors();

    $this->actingAs($this->accounting)->get(route('backlog.index'))
        ->assertInertia(fn ($page) => $page->where('backJobs.meta.total', 1)
            ->where('backJobs.data.0.reference', $this->backJob->reference));
    $this->actingAs($this->accounting)->get(route('backlog.show', $inScope->reference))->assertNotFound();
    $this->actingAs($this->accounting)->get(route('backlog.show', $undecided->reference))->assertNotFound();
    $this->actingAs($this->accounting)->get(route('inquiry.show', 'INQ-O1'))
        ->assertInertia(fn ($page) => $page->has('backJobs', 1)->where('backJobs.0.reference', $this->backJob->reference));

    // Logistics still reads all three.
    $this->actingAs($this->logistics)->get(route('backlog.index'))
        ->assertInertia(fn ($page) => $page->where('backJobs.meta.total', 3));
});
