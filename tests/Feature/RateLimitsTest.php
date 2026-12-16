<?php

use App\Enums\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Route;

/*
 * Every limiter is defined by one loop in AppServiceProvider::configureRateLimits(),
 * per user a minute (per IP for a guest), with the numbers in
 * config/rate-limits.php. So the wiring is checked route by route, and the
 * behaviour once, on one limiter. Fortify defines `login` itself.
 *
 * The cache is the array store, which starts empty with every test.
 */

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
});

it('starts from the agreed limits', function (): void {
    expect(config('rate-limits.per_minute'))->toBe([
        'inquiry-submit' => 5,
        'inquiry-edit' => 10,
        'address-book-save' => 20,
        'account-save' => 20,
        'brand-save' => 20,
        'showcase-save' => 20,
        'product-save' => 30,
        'service-save' => 20,
        'quotation-preview' => 120,
        'ph-address-search' => 120,
        'inquiry-files' => 120,
        'assistant' => 10,
        'booking' => 10,
        'redemption' => 10,
        'saved-stone' => 60,
        'group-create' => 10,
        'heavy-reads' => 120,
        'register' => 5,
        'social-login' => 10,
        'password-reset' => 5,
        'messages' => 60,
        'message-receipts' => 120,
        'message-typing' => 60,
        'message-assignment' => 10,
        'message-people' => 60,
        'message-attachments' => 300,
        'notifications' => 120,
        'payment-request' => 20,
        'payment-start' => 10,
        'paymongo-webhook' => 600,
    ]);
});

it('puts each write and heavy read behind its limiter', function (string $route, string $limiter): void {
    expect(Route::getRoutes()->getByName($route)?->gatherMiddleware())->toContain("throttle:{$limiter}");
})->with([
    ['quote.inquire.store', 'inquiry-submit'],
    ['leads.inquiries.store', 'inquiry-submit'],
    ['quote.update', 'inquiry-edit'],
    ['quote.cancel', 'inquiry-edit'],
    ['profile.addresses.store', 'address-book-save'],
    ['profile.addresses.update', 'address-book-save'],
    ['profile.addresses.default', 'address-book-save'],
    ['profile.addresses.destroy', 'address-book-save'],
    ['accounts.store', 'account-save'],
    ['accounts.update', 'account-save'],
    ['accounts.status', 'account-save'],
    ['accounts.archive', 'account-save'],
    ['dashboard.brands.store', 'brand-save'],
    ['dashboard.brands.update', 'brand-save'],
    ['dashboard.brands.archive', 'brand-save'],
    ['dashboard.showcases.store', 'showcase-save'],
    ['dashboard.showcases.update', 'showcase-save'],
    ['dashboard.showcases.archive', 'showcase-save'],
    ['dashboard.products.stones.store', 'product-save'],
    ['dashboard.products.stones.update', 'product-save'],
    ['dashboard.products.stones.status', 'product-save'],
    ['dashboard.products.stones.archive', 'product-save'],
    ['dashboard.products.furniture.store', 'product-save'],
    ['dashboard.products.furniture.update', 'product-save'],
    ['dashboard.products.furniture.status', 'product-save'],
    ['dashboard.products.furniture.archive', 'product-save'],
    ['dashboard.services.store', 'service-save'],
    ['dashboard.services.update', 'service-save'],
    ['dashboard.services.status', 'service-save'],
    ['dashboard.services.archive', 'service-save'],
    ['dashboard.services.lists.store', 'service-save'],
    ['dashboard.services.lists.update', 'service-save'],
    ['dashboard.services.lists.status', 'service-save'],
    ['dashboard.services.lists.archive', 'service-save'],
    ['ph.regions', 'ph-address-search'],
    ['ph.barangays', 'ph-address-search'],
    ['ph.resolve', 'ph-address-search'],
    ['inquiry.files.show', 'inquiry-files'],
    ['assistant.quotations.preview', 'quotation-preview'],
    ['assistant.quotations.photos', 'quotation-preview'],
    ['leads.inquiries.status', 'inquiry-edit'],
    ['inquiries.coordinator', 'inquiry-edit'],
    ['backlog.store', 'inquiry-edit'],
    ['backlog.update', 'inquiry-edit'],
    ['backlog.cancel', 'inquiry-edit'],
    ['backlog.scope', 'inquiry-edit'],
    ['backlog.hand-off', 'inquiry-edit'],
    ['backlog.schedules.store', 'inquiry-edit'],
    ['backlog.schedules.approve', 'inquiry-edit'],
    ['backlog.schedules.reject', 'inquiry-edit'],
    ['backlog.process', 'inquiry-edit'],
    ['backlog.status', 'inquiry-edit'],
    ['inquiries.quotation-approvals.approve', 'inquiry-edit'],
    ['inquiries.quotation-approvals.reject', 'inquiry-edit'],
    ['inquiries.quotation-approvals.withdraw', 'inquiry-edit'],
    ['inquiries.quotation-approvals.file', 'inquiry-files'],
    ['backlog.quotation-approvals.approve', 'inquiry-edit'],
    ['backlog.quotation-approvals.reject', 'inquiry-edit'],
    ['backlog.quotation-approvals.withdraw', 'inquiry-edit'],
    ['backlog.quotation-approvals.file', 'inquiry-files'],
    ['schedule.book.store', 'booking'],
    ['rewards.redemptions.store', 'redemption'],
    ['redemptions.approve', 'redemption'],
    ['redemptions.decline', 'redemption'],
    ['saved.store', 'saved-stone'],
    ['saved.destroy', 'saved-stone'],
    ['inbox.groups.store', 'group-create'],
    ['inbox.members.store', 'group-create'],
    ['home.index', 'heavy-reads'],
    ['saved.index', 'heavy-reads'],
    ['sitemap', 'heavy-reads'],
    ['inbox.send', 'messages'],
    ['inbox.read', 'message-receipts'],
    ['inbox.delivered', 'message-receipts'],
    ['inbox.claim', 'message-assignment'],
    ['notifications.index', 'notifications'],
    ['notifications.open', 'notifications'],
    ['notifications.read-all', 'notifications'],
    ['inquiries.payment-requests.store', 'payment-request'],
    ['payment-requests.destroy', 'payment-request'],
    ['quote.payments.store', 'payment-start'],
    ['payments.return', 'heavy-reads'],
    ['webhooks.paymongo', 'paymongo-webhook'],
    ['inbox.people', 'message-people'],
    ['inbox.attachments.show', 'message-attachments'],
    ['register.store', 'register'],
    ['auth.google.redirect', 'social-login'],
    ['auth.google.callback', 'social-login'],
    ['auth.google.finish.store', 'social-login'],
    ['social.google.connect', 'social-login'],
    ['password.email', 'password-reset'],
    ['password.update', 'password-reset'],
    ['login.store', 'login'],
]);

it('answers 429 past the configured limit, says when to retry, counts each user on their own, and lets the user back in a minute later', function (): void {
    // Lowered, which also shows the number is read from config. Each request is
    // refused by validation, which is what a stuck retry loop looks like.
    config(['rate-limits.per_minute.booking' => 2]);
    $first = inquiryClient();
    $second = inquiryClient();

    $this->actingAs($first)->postJson(route('schedule.book.store'))->assertUnprocessable();
    $this->actingAs($first)->postJson(route('schedule.book.store'))->assertUnprocessable();
    $this->actingAs($first)->postJson(route('schedule.book.store'))->assertTooManyRequests()->assertHeader('Retry-After');
    $this->actingAs($second)->postJson(route('schedule.book.store'))->assertUnprocessable();

    $this->travel(61)->seconds();

    $this->actingAs($first)->postJson(route('schedule.book.store'))->assertUnprocessable();
});

it('counts both inquiry doors against one budget', function (): void {
    config(['rate-limits.per_minute.inquiry-submit' => 2]);
    $admin = User::factory()->role(Role::Admin)->create();

    $this->actingAs($admin)->postJson(route('quote.inquire.store'));
    $this->actingAs($admin)->postJson(route('leads.inquiries.store', 'LEAD-0000'));

    $this->actingAs($admin)->postJson(route('quote.inquire.store'))->assertTooManyRequests();
});
