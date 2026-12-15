<?php

use App\Enums\MessageType;
use App\Enums\OnlinePaymentStatus;
use App\Enums\PaymentRequestStatus;
use App\Enums\PaymentStatus;
use App\Enums\Role;
use App\Http\Resources\Message\MessageResource;
use App\Models\Inquiry;
use App\Models\Message;
use App\Models\OnlinePayment;
use App\Models\PaymentRequest;
use App\Models\User;
use App\Repositories\Contracts\MessageRepositoryInterface;
use App\Services\Payments\InquiryPaymentPanel;
use App\Services\Payments\PaymentRequestService;
use Illuminate\Http\Client\Request as HttpClientRequest;
use Illuminate\Support\Facades\Http;

/*
 * Accounting's payment requests: an amount the client is asked to pay
 * online, posted as a card in the inquiry's thread, never asking for more
 * than is owed once the open requests are counted, and withdrawn with any
 * checkout the client has open for it.
 */

beforeEach(function (): void {
    seedInquiryCatalog();
    enableOnlinePayments();
    fakePaymongo();
});

/** An accounting user who reads the inquiry. */
function accountingFor(Inquiry $inquiry): User
{
    $accounting = User::factory()->role(Role::Accounting)->create();
    letStaffRead($inquiry, $accounting);

    return $accounting;
}

it('posts a payment request card in the client\'s Regray Team thread when accounting asks for a payment', function (): void {
    $client = inquiryClient();
    $thread = supportThreadFor($client);
    $inquiry = payableInquiry($client);
    $accounting = accountingFor($inquiry);

    $this->actingAs($accounting)
        ->post(route('inquiries.payment-requests.store', $inquiry->reference), ['amount' => '50000.00', 'label' => '50% down payment', 'note' => 'Due before production.'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $request = PaymentRequest::query()->sole();
    $card = Message::query()->where('conversation_id', $thread->id)->where('type', MessageType::PaymentRequestCard->value)->sole();

    expect($request->amount_centavos)->toBe(5_000_000)
        ->and($request->label)->toBe('50% down payment')
        ->and($request->note)->toBe('Due before production.')
        ->and($request->status)->toBe(PaymentRequestStatus::Open)
        ->and($request->requested_by)->toBe($accounting->id)
        ->and($card->payment_request_id)->toBe($request->id)
        ->and($card->inquiry_id)->toBe($inquiry->id);
});

it('shows the client the card with Pay and each method\'s fee, and staff the card without them', function (): void {
    config(['payments.methods.gcash.pass_on_fee' => true]);
    $client = inquiryClient();
    $thread = supportThreadFor($client);
    $inquiry = payableInquiry($client);

    $this->actingAs(accountingFor($inquiry))
        ->post(route('inquiries.payment-requests.store', $inquiry->reference), ['amount' => '10000', 'label' => 'Down payment']);

    $cardFor = fn (User $viewer): array => collect($this->actingAs($viewer)->getJson(route('inbox.thread', $thread))->json('messages'))
        ->firstWhere('type', MessageType::PaymentRequestCard->value)['paymentRequestCard'];

    $clientCard = $cardFor($client);
    $gcash = collect($clientCard['methods'])->firstWhere('method', 'gcash');

    expect($clientCard['canPay'])->toBeTrue()
        ->and($clientCard['amount'])->toBe(1_000_000)
        ->and($clientCard['payUrl'])->toBe(route('quote.payments.store', $inquiry->reference, absolute: false))
        // ₱10,000 grossed up at GCash's 2.5%: 1,000,000 / 0.975, rounded up.
        ->and($gcash)->toMatchArray(['fee' => 25_642, 'total' => 1_025_642, 'available' => true]);

    // Staff read the same card without Pay (the resource as a staff reader's thread builds it).
    $message = app(MessageRepositoryInterface::class)->loadForDisplay(Message::query()->where('type', MessageType::PaymentRequestCard->value)->sole());
    $staffCard = (new MessageResource($message, $thread, User::factory()->role(Role::Accounting)->create()))->resolve()['paymentRequestCard'];

    expect($staffCard['canPay'])->toBeFalse()
        ->and($staffCard['methods'])->toBe([])
        ->and($staffCard['payUrl'])->toBeNull();
});

it('refuses a request while the inquiry is not being collected', function (PaymentStatus $status): void {
    $inquiry = payableInquiry(inquiryClient(), $status);

    $this->actingAs(accountingFor($inquiry))
        ->post(route('inquiries.payment-requests.store', $inquiry->reference), ['amount' => '1000', 'label' => 'Balance'])
        ->assertSessionHasErrors(['amount' => PaymentRequestService::MESSAGE_NOT_PAYABLE]);

    expect(PaymentRequest::query()->exists())->toBeFalse();
})->with([
    'fully paid' => [PaymentStatus::FullyPaid],
    'refunded' => [PaymentStatus::Refunded],
]);

it('offers and accepts a request only when the client can pay online', function (Closure $switch, bool $isOpen): void {
    $client = inquiryClient();
    $inquiry = payableInquiry($client);
    $accounting = accountingFor($inquiry);
    $switch($client);

    $response = $this->actingAs($accounting)
        ->post(route('inquiries.payment-requests.store', $inquiry->reference), ['amount' => '1000', 'label' => 'Down payment']);
    $panel = app(InquiryPaymentPanel::class)->for($accounting, $inquiry->refresh());

    if ($isOpen) {
        $response->assertSessionHasNoErrors();
    } else {
        $response->assertSessionHasErrors(['amount' => PaymentRequestService::MESSAGE_NOT_OPEN]);
    }

    expect(PaymentRequest::query()->exists())->toBe($isOpen)
        ->and($panel['canRequest'] ?? false)->toBe($isOpen)
        ->and(($panel['requestUrl'] ?? null) !== null)->toBe($isOpen);
})->with([
    'online payments off' => [fn (User $client) => config(['payments.enabled' => false]), false],
    'a pilot the client is not in' => [fn (User $client) => config(['payments.pilot_emails' => ['someone.else@example.test']]), false],
    'a pilot the client is in' => [fn (User $client) => config(['payments.pilot_emails' => [strtolower($client->email)]]), true],
]);

it('refuses a request for more than the balance less the requests still open', function (): void {
    $inquiry = payableInquiry(inquiryClient(), total: '100000.00');
    $accounting = accountingFor($inquiry);

    $this->actingAs($accounting)
        ->post(route('inquiries.payment-requests.store', $inquiry->reference), ['amount' => '60000', 'label' => 'Down payment'])
        ->assertSessionHasNoErrors();

    $this->actingAs($accounting)
        ->post(route('inquiries.payment-requests.store', $inquiry->reference), ['amount' => '40000.01', 'label' => 'Balance'])
        ->assertSessionHasErrors(['amount' => 'Ask for at most ₱40,000.00: the balance less the requests still open.']);

    expect(PaymentRequest::query()->count())->toBe(1);
});

it('refuses a request below the minimum', function (): void {
    $inquiry = payableInquiry(inquiryClient());

    $this->actingAs(accountingFor($inquiry))
        ->post(route('inquiries.payment-requests.store', $inquiry->reference), ['amount' => '99.99', 'label' => 'Deposit'])
        ->assertSessionHasErrors(['amount' => 'Ask for at least ₱100.00.']);
});

it('lets only payment staff ask for a payment', function (Role $role, int $status): void {
    $client = inquiryClient();
    $inquiry = payableInquiry($client);
    $user = $role === Role::Client ? $client : User::factory()->role($role)->create();

    if ($role !== Role::Client) {
        letStaffRead($inquiry, $user);
    }

    $this->actingAs($user)
        ->post(route('inquiries.payment-requests.store', $inquiry->reference), ['amount' => '1000', 'label' => 'Deposit'])
        ->assertStatus($status);

    expect(PaymentRequest::query()->exists())->toBeFalse();
})->with([
    'sales' => [Role::Sales, 403],
    'logistics' => [Role::Logistics, 403],
    'the client' => [Role::Client, 403],
]);

it('treats an inquiry the user does not read as missing', function (): void {
    $inquiry = payableInquiry(inquiryClient());

    $this->actingAs(User::factory()->role(Role::Sales)->create())
        ->post(route('inquiries.payment-requests.store', $inquiry->reference), ['amount' => '1000', 'label' => 'Deposit'])
        ->assertNotFound();
});

it('withdraws a request, expiring the checkout the client had open for it', function (): void {
    $client = inquiryClient();
    supportThreadFor($client);
    $inquiry = payableInquiry($client);
    $accounting = accountingFor($inquiry);

    $this->actingAs($accounting)->post(route('inquiries.payment-requests.store', $inquiry->reference), ['amount' => '1000', 'label' => 'Deposit']);
    $request = PaymentRequest::query()->sole();
    startOnlinePayment($client, $inquiry, ['method' => 'gcash', 'paymentRequestId' => $request->id])->assertRedirect();

    $this->actingAs($accounting)
        ->delete(route('payment-requests.destroy', $request))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($request->refresh()->status)->toBe(PaymentRequestStatus::Cancelled)
        ->and($request->cancel_reason)->toBe("Withdrawn by {$accounting->name}.")
        ->and(OnlinePayment::query()->sole()->status)->toBe(OnlinePaymentStatus::Expired);

    Http::assertSent(fn (HttpClientRequest $sent): bool => $sent->method() === 'POST' && str_ends_with($sent->url(), '/v1/checkout_sessions/cs_test_1/expire'));
});

it('refuses to withdraw a request that is no longer open', function (): void {
    $inquiry = payableInquiry(inquiryClient());
    $accounting = accountingFor($inquiry);
    $request = PaymentRequest::query()->create(['inquiry_id' => $inquiry->id, 'amount_centavos' => 100_000, 'label' => 'Deposit', 'status' => PaymentRequestStatus::Paid, 'paid_at' => now()]);

    $this->actingAs($accounting)
        ->delete(route('payment-requests.destroy', $request))
        ->assertSessionHasErrors(['request' => 'This request is already paid.']);
});
