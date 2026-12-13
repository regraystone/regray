<?php

use App\Enums\NotificationType;
use App\Enums\PaymentStatus;
use App\Enums\RedemptionStatus;
use App\Enums\RewardKind;
use App\Enums\RewardTier;
use App\Enums\Role;
use App\Enums\SalesStatus;
use App\Models\Inquiry;
use App\Models\RewardRedemption;
use App\Models\User;
use App\Models\UserNotification;
use App\Services\ClientService;
use App\Services\Notification\NotificationService;
use App\Services\Rewards\RewardsService;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Regray Rewards: points earned on fully paid inquiries at the tier held
 * before each, the client's Rewards page, asking to redeem (which holds the
 * points), and staff approving or declining, each told to whom it concerns.
 */

beforeEach(function (): void {
    seedInquiryCatalog();
});

/** An approved inquiry with a contract total, at this payment status, paid on `$paidAt`. */
function rewardInquiry(User $client, string $total, PaymentStatus $payment = PaymentStatus::FullyPaid, SalesStatus $sales = SalesStatus::Won, string $paidAt = '2026-12-01 10:00'): Inquiry
{
    $inquiry = makeInquiry($client, attributes: ['sales_status' => $sales, 'payment_status' => $payment]);
    $inquiry->forceFill(['contract_total' => $total, 'payment_status_changed_at' => $paidAt])->save();

    return $inquiry;
}

/** A client with `$points` available: one fully paid inquiry at Silver. */
function clientWithPoints(int $points = 4000): User
{
    $client = inquiryClient();
    rewardInquiry($client, (string) ($points * 25));

    return $client;
}

it('earns one point per ₱25 at the tier reached before each purchase', function (): void {
    expect(RewardTier::forLifetime('999999.99'))->toBe(RewardTier::Silver)
        ->and(RewardTier::forLifetime('1000000'))->toBe(RewardTier::Gold)
        ->and(RewardTier::forLifetime('5000000'))->toBe(RewardTier::Platinum)
        ->and(RewardTier::forLifetime('10000000'))->toBe(RewardTier::Black)
        ->and(RewardTier::Silver->pointsFor('24.99'))->toBe(0)
        ->and(RewardTier::Gold->pointsFor('1000000'))->toBe(60000)
        ->and(RewardTier::Black->pointsFor('100'))->toBe(12);

    $client = inquiryClient();
    rewardInquiry($client, '1200000.00', paidAt: '2026-11-01 10:00');
    rewardInquiry($client, '100000.00', paidAt: '2026-11-20 10:00');
    rewardInquiry($client, '40000.00', PaymentStatus::Partial);
    // Sent for refund, refunded or never approved: no points.
    rewardInquiry($client, '500000.00', sales: SalesStatus::ForRefund);
    rewardInquiry($client, '500000.00', PaymentStatus::Refunded, SalesStatus::Rejected);

    $account = app(RewardsService::class)->account(null, $client);

    // ₱1.2M at Silver (1%), then ₱100k at Gold (1.5%); ₱40k still being paid, at Gold.
    expect($account['earned'])->toBe(48000 + 6000)
        ->and($account['tier'])->toBe(RewardTier::Gold)
        ->and($account['lifetimeCentavos'])->toBe(130000000)
        ->and($account['pending'])->toBe(2400)
        ->and($account['available'])->toBe(54000);
});

it('shows the client their points, tier, progress and history', function (): void {
    $client = inquiryClient();
    rewardInquiry($client, '3000000.00');
    RewardRedemption::factory()->create([
        'client_id' => app(ClientService::class)->findOrCreateForUser($client)->id,
        'reward' => RewardKind::DeliveryCredit,
        'points' => 10000,
    ]);

    $this->actingAs($client)->get(route('rewards.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('rewards')
            // Gold now, from ₱3M; the purchase itself earned at Silver.
            ->where('rewards.tier', 'gold')
            ->where('rewards.earned', 120000)
            ->where('rewards.held', 10000)
            ->where('rewards.available', 110000)
            ->where('rewards.availableValueCentavos', 2750000)
            ->where('rewards.lifetimeCentavos', 300000000)
            ->where('rewards.nextTier.tier', 'platinum')
            ->has('rewards.history', 2)
            ->where('minimumRedemption', RewardsService::MINIMUM_REDEMPTION)
            ->has('rewardKinds', count(RewardKind::cases())));
});

it('holds the points of a request and tells the staff who decide it', function (): void {
    $client = clientWithPoints(4000);
    $accounting = User::factory()->role(Role::Accounting)->create();
    $owner = User::factory()->role(Role::Owner)->create();

    $this->actingAs($client)
        ->post(route('rewards.redemptions.store'), ['reward' => 'installation_credit', 'points' => 3000, 'note' => 'For the kitchen'])
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    $redemption = RewardRedemption::query()->sole();

    expect($redemption->status)->toBe(RedemptionStatus::Pending)
        ->and($redemption->points)->toBe(3000)
        ->and(app(RewardsService::class)->account($redemption->client, $client)['available'])->toBe(1000)
        ->and(notificationBodies($accounting))->toBe(["{$client->name} asked to redeem 3,000 points for an installation credit."])
        ->and(notificationBodies($owner))->toBe([]);

    // What is held cannot be asked for again.
    $this->actingAs($client)
        ->post(route('rewards.redemptions.store'), ['reward' => 'product_credit', 'points' => 2000])
        ->assertSessionHasErrors(['points' => 'You have 1,000 points to redeem.']);
});

it('refuses fewer points than the minimum, more than the client has, or an unknown reward', function (array $input, string $field): void {
    $client = clientWithPoints(4000);

    $this->actingAs($client)
        ->post(route('rewards.redemptions.store'), $input)
        ->assertSessionHasErrors($field);

    expect(RewardRedemption::query()->count())->toBe(0);
})->with([
    'too few' => [['reward' => 'product_credit', 'points' => 999], 'points'],
    'too many' => [['reward' => 'product_credit', 'points' => 4001], 'points'],
    'unknown reward' => [['reward' => 'cash', 'points' => 1000], 'reward'],
]);

it('spends the points once approved, and tells the client', function (): void {
    $client = clientWithPoints(4000);
    $accounting = User::factory()->role(Role::Accounting)->create();
    $redemption = RewardRedemption::factory()->create([
        'client_id' => app(ClientService::class)->findOrCreateForUser($client)->id,
        'reward' => RewardKind::ProductCredit,
        'points' => 4000,
    ]);

    $this->actingAs($accounting)->post(route('redemptions.approve', $redemption))->assertRedirect()->assertSessionHasNoErrors();

    $redemption->refresh();
    $account = app(RewardsService::class)->account($redemption->client, $client);

    expect($redemption->status)->toBe(RedemptionStatus::Approved)
        ->and($redemption->decided_by)->toBe($accounting->id)
        ->and($account['redeemed'])->toBe(4000)
        ->and($account['available'])->toBe(0)
        ->and(notificationBodies($client))->toBe(['Your request to redeem 4,000 points for a product credit was approved.']);

    // A request is decided once.
    $this->actingAs($accounting)->post(route('redemptions.decline', $redemption), ['reason' => 'Changed my mind'])
        ->assertSessionHasErrors(['redemption' => 'This request has already been approved.']);
});

it('gives the points back when declined, with the reason the client is told', function (): void {
    $client = clientWithPoints(4000);
    $admin = User::factory()->role(Role::Admin)->create();
    $redemption = RewardRedemption::factory()->create([
        'client_id' => app(ClientService::class)->findOrCreateForUser($client)->id,
        'reward' => RewardKind::FurnitureAccessories,
        'points' => 2500,
    ]);

    $this->actingAs($admin)->post(route('redemptions.decline', $redemption), ['reason' => ''])
        ->assertSessionHasErrors('reason');

    $this->actingAs($admin)->post(route('redemptions.decline', $redemption), ['reason' => 'That item is out of stock.'])
        ->assertSessionHasNoErrors();

    expect($redemption->refresh()->status)->toBe(RedemptionStatus::Declined)
        ->and(app(RewardsService::class)->account($redemption->client, $client)['available'])->toBe(4000)
        ->and(notificationBodies($client))->toBe(['Your request to redeem 2,500 points for furniture and home accessories was declined: That item is out of stock.']);
});

it('refuses to approve a request the client no longer has the points for', function (): void {
    $client = inquiryClient();
    $inquiry = rewardInquiry($client, '100000.00');
    $accounting = User::factory()->role(Role::Accounting)->create();
    $redemption = RewardRedemption::factory()->create([
        'client_id' => app(ClientService::class)->findOrCreateForUser($client)->id,
        'points' => 4000,
    ]);

    // The project is sent for refund after the request: its points no longer count.
    $inquiry->forceFill(['sales_status' => SalesStatus::ForRefund])->save();

    $this->actingAs($accounting)->post(route('redemptions.approve', $redemption))
        ->assertSessionHasErrors(['redemption' => 'The client no longer has enough points for this request.']);

    expect($redemption->refresh()->status)->toBe(RedemptionStatus::Pending);
});

it('lists the requests for staff, waiting first, with what each client has left', function (): void {
    $client = clientWithPoints(5000);
    $member = app(ClientService::class)->findOrCreateForUser($client);
    RewardRedemption::factory()->create(['client_id' => $member->id, 'points' => 2000]);
    RewardRedemption::factory()->declined()->create(['client_id' => $member->id, 'points' => 1000]);

    $this->actingAs(User::factory()->role(Role::Owner)->create())->get(route('redemptions.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->component('redemptions')
            ->has('pending', 1)
            ->where('pending.0.points', 2000)
            ->where('pending.0.client', $member->full_name)
            ->has('decided', 1)
            ->where("available.{$member->id}", 3000)
            // The owner reads them; accounting and the admin decide them.
            ->where('canDecide', false));
});

it('leads the client to their Rewards page and staff to Redemptions from the bell', function (): void {
    $client = clientWithPoints();
    $accounting = User::factory()->role(Role::Accounting)->create();
    $redemption = RewardRedemption::factory()->create(['client_id' => app(ClientService::class)->findOrCreateForUser($client)->id]);
    $stranger = inquiryClient();

    $open = function (User $user) use ($redemption) {
        app(NotificationService::class)->send([$user], NotificationType::Reward, $redemption->id, 'About points');
        $notification = UserNotification::query()->where('user_id', $user->id)->latest('id')->firstOrFail();

        return $this->actingAs($user)->postJson(route('notifications.open', $notification))->assertOk()->json('url');
    };

    expect($open($client))->toBe(route('rewards.index'))
        ->and($open($accounting))->toBe(route('redemptions.index'))
        ->and($open($stranger))->toBeNull();
});
