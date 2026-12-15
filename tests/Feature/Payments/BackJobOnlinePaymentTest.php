<?php

use App\Enums\BackJobScope;
use App\Enums\InquiryStatus;
use App\Enums\MessageType;
use App\Enums\PaymentMethod;
use App\Enums\PaymentRequestStatus;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Enums\SalesStatus;
use App\Models\BackJobPayment;
use App\Models\Message;
use App\Models\OnlinePayment;
use App\Models\PaymentRequest;
use App\Models\PaymentTransaction;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\Payments\InquiryPaymentPanel;
use Inertia\Testing\AssertableInertia;

/*
 * An out-of-scope back job paid online: accounting asks for a payment from
 * the back job's page, the client pays it from the card in the inquiry's
 * thread, and the payment is the back job's own (back_job_payments, its
 * payment status), never the inquiry's ledger. Its requests and balance are
 * apart from the inquiry's.
 */

beforeEach(function (): void {
    seedInquiryCatalog();
    enableOnlinePayments();
    fakePaymongo();

    $this->client = inquiryClient();
    $this->thread = supportThreadFor($this->client);
    $this->coordinator = User::factory()->role(Role::ServiceCoordinator)->create();
    $this->accounting = User::factory()->role(Role::Accounting)->create();

    $inquiry = makeInquiry($this->client, attributes: ['reference' => 'INQ-BJ1', 'status' => InquiryStatus::Closed]);
    $inquiry->forceFill(['coordinator_id' => $this->coordinator->id])->save();
    $this->inquiry = $inquiry;

    // Quoted, won and billed at ₱10,000.
    $this->backJob = makeBackJob($inquiry, $this->coordinator, [
        'scope' => BackJobScope::OutOfScope,
        'scope_decided_at' => now(),
        'sales_status' => SalesStatus::Won,
        'payment_status' => PaymentStatus::Awaiting,
        'quoted_total' => '10000.00',
        'quote_revision' => 1,
        'contract_total' => '10000.00',
    ]);
});

/** Accounting asks the client to pay part of the back job online. */
function requestBackJobPayment(object $test, User $by, string $amount = '4000.00')
{
    return $test->actingAs($by)->post(route('backlog.payment-requests.store', $test->backJob->reference), [
        'amount' => $amount,
        'label' => 'Shelf down payment',
    ]);
}

it('posts a request for the back job in the client\'s thread, apart from the inquiry\'s requests', function (): void {
    requestBackJobPayment($this, $this->accounting)->assertSessionHasNoErrors()->assertRedirect();

    $request = PaymentRequest::query()->sole();
    $card = Message::query()->where('conversation_id', $this->thread->id)->where('type', MessageType::PaymentRequestCard->value)->sole();

    expect($request->back_job_id)->toBe($this->backJob->id)
        ->and($request->inquiry_id)->toBe($this->inquiry->id)
        ->and($request->amount_centavos)->toBe(400_000)
        ->and($card->payment_request_id)->toBe($request->id);

    // The client's card names the back job and pays toward it.
    $clientCard = collect($this->actingAs($this->client)->getJson(route('inbox.thread', $this->thread))->json('messages'))
        ->firstWhere('type', MessageType::PaymentRequestCard->value)['paymentRequestCard'];

    expect($clientCard['backJob'])->toBe(['reference' => $this->backJob->reference, 'title' => 'Loose tile'])
        ->and($clientCard['canPay'])->toBeTrue();

    // Accounting sees it on the back job's page, with what is left to ask for.
    $this->actingAs($this->accounting)->get(route('backlog.show', $this->backJob->reference))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('onlinePayment.owed', 1_000_000)
            ->where('onlinePayment.openRequested', 400_000)
            ->has('onlinePayment.requests', 1));
});

it('keeps a back job\'s balance and requests apart from the inquiry\'s', function (): void {
    // ₱10,000 billed: ₱4,000 asked, so at most ₱6,000 more.
    requestBackJobPayment($this, $this->accounting)->assertSessionHasNoErrors();
    requestBackJobPayment($this, $this->accounting, '6000.01')->assertSessionHasErrors('amount');
    requestBackJobPayment($this, $this->accounting, '6000.00')->assertSessionHasNoErrors();

    expect(PaymentRequest::query()->where('back_job_id', $this->backJob->id)->sum('amount_centavos'))->toEqual(1_000_000)
        ->and(PaymentRequest::query()->whereNull('back_job_id')->exists())->toBeFalse();
});

it('records a back job paid online as the back job\'s payment, never the inquiry\'s', function (): void {
    $inquiryPaymentStatus = $this->inquiry->payment_status;
    requestBackJobPayment($this, $this->accounting)->assertSessionHasNoErrors();
    $request = PaymentRequest::query()->sole();

    startOnlinePayment($this->client, $this->inquiry, ['method' => 'gcash', 'paymentRequestId' => $request->id])->assertRedirect();
    $payment = OnlinePayment::query()->sole();
    paymongoPays($payment);

    $this->actingAs($this->client)->get(route('payments.return', $payment))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('inquiry.paidToward', $this->backJob->reference));

    $payment->refresh();
    $entry = BackJobPayment::query()->sole();
    $history = $this->backJob->history()->where('track', 'payment')->latest('id')->first();

    expect($payment->back_job_id)->toBe($this->backJob->id)
        ->and($payment->back_job_payment_id)->toBe($entry->id)
        ->and($payment->payment_transaction_id)->toBeNull()
        ->and($entry->amount)->toBe('4000.00')
        ->and($entry->method)->toBe(PaymentMethod::Online)
        ->and($entry->reference)->toBe("pay_test_{$payment->id}")
        ->and($entry->recorded_by)->toBeNull()
        ->and($this->backJob->refresh()->payment_status)->toBe(PaymentStatus::Partial)
        ->and($history->to_status)->toBe('partial')
        ->and($history->changed_by)->toBeNull()
        ->and($request->refresh()->status)->toBe(PaymentRequestStatus::Paid)
        ->and(PaymentTransaction::query()->exists())->toBeFalse()
        ->and($this->inquiry->refresh()->payment_status)->toBe($inquiryPaymentStatus)
        ->and(Message::query()->where('conversation_id', $this->thread->id)->where('type', MessageType::PaymentReceiptCard->value)->value('online_payment_id'))->toBe($payment->id)
        ->and(UserNotification::query()->where('user_id', $this->coordinator->id)->where('body', 'like', "%paid online on back job {$this->backJob->reference}%")->exists())->toBeTrue();

    // Paying the rest brings it to fully paid.
    requestBackJobPayment($this, $this->accounting, '6000.00')->assertSessionHasNoErrors();
    $rest = PaymentRequest::query()->latest('id')->first();
    startOnlinePayment($this->client, $this->inquiry, ['method' => 'card', 'paymentRequestId' => $rest->id])->assertRedirect();
    $second = OnlinePayment::query()->latest('id')->first();
    paymongoPays($second, source: 'card');
    $this->actingAs($this->client)->get(route('payments.return', $second))->assertOk();

    expect($this->backJob->refresh()->payment_status)->toBe(PaymentStatus::FullyPaid)
        ->and($this->backJob->payments()->sum('amount'))->toEqual(10000);
});

it('lets only those who move a back job\'s payment ask for one', function (): void {
    $sales = User::factory()->role(Role::Sales)->create();
    assignInquiry($this->inquiry, $sales);

    requestBackJobPayment($this, $sales)->assertForbidden();
    requestBackJobPayment($this, $this->client)->assertForbidden();

    expect(PaymentRequest::query()->exists())->toBeFalse();
});

it('refuses a request on a back job that is not being collected', function (array $state): void {
    $this->backJob->forceFill($state)->save();

    requestBackJobPayment($this, $this->accounting)->assertSessionHasErrors('amount');

    expect(PaymentRequest::query()->exists())->toBeFalse();
})->with([
    'fully paid' => [['payment_status' => PaymentStatus::FullyPaid]],
    'cancelled' => [['cancelled_at' => now(), 'cancel_reason' => 'Client changed their mind.']],
]);

it('lets accounting withdraw a back job\'s request', function (): void {
    requestBackJobPayment($this, $this->accounting)->assertSessionHasNoErrors();
    $request = PaymentRequest::query()->sole();

    $this->actingAs($this->coordinator)->delete(route('payment-requests.destroy', $request))->assertForbidden();
    $this->actingAs($this->accounting)->delete(route('payment-requests.destroy', $request))->assertRedirect();

    expect($request->refresh()->status)->toBe(PaymentRequestStatus::Cancelled);
});

it('keeps the back job\'s requests and payments off the inquiry\'s own payments panel', function (): void {
    requestBackJobPayment($this, $this->accounting)->assertSessionHasNoErrors();
    // The inquiry is being collected too, with nothing asked for on it.
    $this->inquiry->forceFill(['sales_status' => SalesStatus::Won, 'payment_status' => PaymentStatus::Partial, 'quoted_total' => '50000.00', 'contract_total' => '50000.00', 'quote_revision' => 1])->save();

    $panel = app(InquiryPaymentPanel::class)->for($this->client, $this->inquiry->refresh());

    expect($panel['requests'])->toBe([])
        ->and($panel['openRequested'])->toBe(0);
});
