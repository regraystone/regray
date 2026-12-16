<?php

use App\Enums\Permission;
use App\Enums\Role;
use App\Enums\SalesStatus;
use App\Http\Middleware\HandleInertiaRequests;
use App\Models\User;
use Database\Seeders\FurnitureSeeder;
use Database\Seeders\RolePermissionSeeder;
use Database\Seeders\ShowcaseCategorySeeder;
use Database\Seeders\ShowcaseSeeder;
use Database\Seeders\StoneSeeder;
use Illuminate\Http\Request;
use Illuminate\Routing\Route as RoutingRoute;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Who reaches which page. Two tests carry it between them: the guard map pins
 * which permissions guard every route, and the role walk opens every page as
 * every role and expects what the matrix grants (PermissionMatrixTest pins the
 * matrix itself). Between them a route, a guard or a grant cannot change
 * without one of them failing.
 */

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

/**
 * Every guarded workspace page, with the parameters each route needs.
 *
 * The public catalogue (a brand and its products, the showcase catch-all) is
 * not here: it never refuses anyone, so there is no 403 or login redirect for
 * the walk below to check. Its guard, which is none at all, is pinned by the
 * guard map instead.
 *
 * @return array<string, array<string, string>>
 */
function workspacePages(): array
{
    return [
        'home.index' => [],
        'home.show' => ['slug' => 'ginza-one'],
        'dashboard.brands.show' => ['brand' => 'regray-stone'],
        'dashboard.brands.company-profile' => ['brand' => 'regray-stone'],
        'dashboard.brands.stones.show' => ['brand' => 'regray-stone', 'stone' => 'arctic-pink'],
        'dashboard.brands.furniture.show' => ['brand' => 'regray-stone', 'furniture' => 'alora'],
        'insight.index' => [],
        'assistant.index' => [],
        'assistant.settings' => [],
        'saved.index' => [],
        'saved.show' => ['stone' => 'arctic-pink'],
        'saved.furniture.show' => ['furniture' => 'alora'],
        'sales.index' => [],
        'quote.index' => [],
        'inquiry.index' => [],
        'leads.index' => [],
        'quote.inquire' => [],
        'inquiry.inquire' => [],
        'quote.show' => ['reference' => 'INQ-1048'],
        'inquiry.show' => ['reference' => 'INQ-1048'],
        'schedule.index' => [],
        'schedule.book' => [],
        'inbox.index' => [],
        'dashboard.brands.index' => [],
        'products.index' => [],
        'dashboard.products.lists.index' => ['list' => 'stone-types'],
        'services.index' => [],
        'dashboard.services.lists.index' => ['list' => 'service-types'],
        'accounts.index' => [],
        'showcases.index' => [],
        'profile.show' => [],
        'profile.settings' => [],
        'profile.edit' => [],
        'profile.schedule' => [],
        'profile.schedule.book' => [],
        'rewards.index' => [],
        'redemptions.index' => [],
    ];
}

/**
 * The permission guards on a route, read back off the route itself.
 *
 * `can:` carries one permission and a route may stack several, all of which
 * must hold. `can_any:` carries a list, any one of which opens the route.
 * `can:view,conversation` asks a policy about one record, so it is not a
 * permission guard.
 *
 * @return array<int, array{permissions: array<int, string>, alternatives: bool}>
 */
function permissionGuardsFor(string $routeName): array
{
    return collect(Route::getRoutes()->getByName($routeName)->gatherMiddleware())
        ->filter(fn (string $middleware) => Str::startsWith($middleware, ['can:', 'can_any:']))
        ->reject(fn (string $middleware) => Str::startsWith($middleware, 'can:') && str_contains($middleware, ','))
        ->map(fn (string $middleware) => Str::startsWith($middleware, 'can_any:')
            ? ['permissions' => explode(',', Str::after($middleware, 'can_any:')), 'alternatives' => true]
            : ['permissions' => [Str::after($middleware, 'can:')], 'alternatives' => false])
        ->values()
        ->all();
}

/**
 * The permission names a route is guarded by, whichever shape the guard takes.
 *
 * @return array<int, string>
 */
function guardsFor(string $routeName): array
{
    return collect(permissionGuardsFor($routeName))
        ->flatMap(fn (array $guard) => $guard['permissions'])
        ->unique()
        ->values()
        ->all();
}

/** Whether a role's grants satisfy a route's guards. */
function guardsAllow(string $role, string $routeName): bool
{
    $guards = permissionGuardsFor($routeName);
    $granted = RolePermissionSeeder::MATRIX[$role];

    return $guards !== [] && collect($guards)->every(fn (array $guard) => $guard['alternatives']
        ? array_intersect($guard['permissions'], $granted) !== []
        : array_diff($guard['permissions'], $granted) === []);
}

/**
 * Every named web route that answers a signed-in user, so a guard is expected
 * on it: not the session, dev, redirect or Livewire routes.
 *
 * @return Collection<int, RoutingRoute>
 */
function pageRoutes(): Collection
{
    return collect(Route::getRoutes()->getRoutes())
        ->filter(fn (RoutingRoute $route) => $route->getName() !== null)
        ->filter(fn (RoutingRoute $route) => in_array('web', $route->gatherMiddleware(), true))
        ->reject(fn (RoutingRoute $route) => in_array($route->getName(), ['home', 'dashboard'], true) || Str::startsWith($route->getName(), [
            'login', 'logout', 'register', 'password.', 'two-factor', 'verification.',
            'boost.', '_boost', '_inertia', 'storage.', 'livewire.', 'default-livewire.',
        ]));
}

test('guards every route with exactly these permissions', function () {
    $p = fn (Permission ...$permissions): array => array_map(fn (Permission $permission) => $permission->value, $permissions);
    $inquire = $p(Permission::InquiriesView, Permission::InquiriesCreate);
    $clientInquire = $p(Permission::QuotationsView, Permission::InquiriesCreate);
    $messages = $p(Permission::MessagesView);

    $expected = [
        'home.index' => $p(Permission::HomeView),
        'home.show' => $p(Permission::HomeStoneView, Permission::HomeShowcasesView),
        // The public catalogue answers guests, so it carries no permission.
        'brands.show' => [],
        'brands.company-profile' => [],
        'brands.stones.show' => [],
        'brands.furniture.show' => [],
        'stone.show' => [],
        // The company pages answer everyone, signed in or not.
        'company.brands' => [],
        'company.showroom' => [],
        'company.about' => [],
        'company.news' => [],
        'company.contact' => [],
        'company.rewards' => [],
        // What search engines read.
        'robots' => [],
        'sitemap' => [],
        // Signing in and up with Google happens before there is a signed-in user.
        'auth.google.redirect' => [],
        'auth.google.callback' => [],
        'auth.google.finish' => [],
        'auth.google.finish.store' => [],
        'auth.google.confirm' => [],
        'auth.google.confirm.store' => [],
        'auth.google.confirm.cancel' => [],
        'dashboard.brands.show' => $p(Permission::HomeView),
        'dashboard.brands.company-profile' => $p(Permission::HomeView),
        'dashboard.brands.stones.show' => $p(Permission::HomeStoneView),
        'dashboard.brands.furniture.show' => $p(Permission::HomeView),
        'insight.index' => $p(Permission::OverviewView),
        'assistant.index' => $p(Permission::AssistantUse),
        'rewards.index' => $p(Permission::RewardsView),
        'rewards.redemptions.store' => $p(Permission::RewardsView),
        'redemptions.index' => $p(Permission::RedemptionsView),
        'redemptions.approve' => $p(Permission::RedemptionsView, Permission::RedemptionsUpdate),
        'redemptions.decline' => $p(Permission::RedemptionsView, Permission::RedemptionsUpdate),
        'assistant.settings' => $p(Permission::AssistantUse, Permission::AssistantManage),
        // A message to the assistant, and the reader's own chats: whose chat it is is the controller's to check.
        'assistant.messages.store' => $p(Permission::AssistantUse),
        'assistant.conversations.update' => $p(Permission::AssistantUse),
        'assistant.conversations.destroy' => $p(Permission::AssistantUse),
        'assistant.settings.update' => $p(Permission::AssistantUse, Permission::AssistantManage),
        'assistant.quotations.show' => $p(Permission::AssistantUse, Permission::InquiriesStatusSales),
        'assistant.quotations.update' => $p(Permission::AssistantUse, Permission::InquiriesStatusSales),
        'assistant.quotations.preview' => $p(Permission::AssistantUse, Permission::InquiriesStatusSales),
        'assistant.quotations.pdf' => $p(Permission::AssistantUse, Permission::InquiriesStatusSales),
        'assistant.quotations.photos' => $p(Permission::AssistantUse, Permission::InquiriesStatusSales),
        'saved.index' => $p(Permission::SavedView),
        'saved.show' => $p(Permission::SavedStoneView),
        'saved.furniture.show' => $p(Permission::SavedView),
        'saved.showcase' => $p(Permission::SavedShowcasesView),
        'saved.store' => $p(Permission::SavedView, Permission::SavedManage),
        'saved.destroy' => $p(Permission::SavedView, Permission::SavedManage),
        'saved.furniture.store' => $p(Permission::SavedView, Permission::SavedManage),
        'saved.furniture.destroy' => $p(Permission::SavedView, Permission::SavedManage),
        'saved.folders.index' => $p(Permission::SavedView, Permission::SavedManage),
        'saved.folders.store' => $p(Permission::SavedView, Permission::SavedManage),
        'saved.folders.show' => $p(Permission::SavedView, Permission::SavedManage),
        'saved.folders.update' => $p(Permission::SavedView, Permission::SavedManage),
        'saved.folders.destroy' => $p(Permission::SavedView, Permission::SavedManage),
        'saved.folders.pieces.store' => $p(Permission::SavedView, Permission::SavedManage),
        'saved.folders.pieces.destroy' => $p(Permission::SavedView, Permission::SavedManage),
        'sales.index' => $p(Permission::SalesView),
        'quote.index' => $p(Permission::QuotationsView),
        'quote.cancel' => $p(Permission::QuotationsView),
        'quote.inquire' => $clientInquire,
        'quote.inquire.store' => $clientInquire,
        'quote.edit' => $clientInquire,
        'quote.update' => $clientInquire,
        'quote.show' => $p(Permission::QuotationsView),
        'inquiry.index' => $p(Permission::InquiriesView),
        'inquiry.inquire' => $inquire,
        'inquiry.inquire.accounts' => [...$inquire, Permission::InquiriesCreatePlatform->value],
        'inquiry.direct-clients.store' => $inquire,
        'inquiry.direct-clients.inquiries.store' => $inquire,
        'leads.inquiries.store' => [...$inquire, Permission::InquiriesCreatePlatform->value],
        'inquiry.edit' => $p(Permission::InquiriesEdit),
        'inquiry.update' => $p(Permission::InquiriesEdit),
        'inquiry.show' => $p(Permission::InquiriesView, Permission::QuotationsView),
        // An inquiry's files, for whoever may open its details page.
        'inquiry.files.show' => $p(Permission::InquiriesView, Permission::QuotationsView),
        // The track's own permission is the policy's to check.
        'inquiries.status' => $p(Permission::InquiriesView),
        'inquiries.job-order' => $p(Permission::InquiriesView),
        // Whether it may be given now, or changed, is CoordinatorService's and InquiryPolicy's.
        'inquiries.coordinator' => $p(Permission::InquiriesView, Permission::InquiriesCoordinator),
        // A quote waits for the owner; the policies decide on the inquiry, and who may withdraw it.
        'inquiries.quotation-approvals.approve' => $p(Permission::InquiriesView, Permission::InquiriesQuotationsApprove),
        'inquiries.quotation-approvals.reject' => $p(Permission::InquiriesView, Permission::InquiriesQuotationsApprove),
        'inquiries.quotation-approvals.withdraw' => $p(Permission::InquiriesView),
        'inquiries.quotation-approvals.file' => $p(Permission::InquiriesView),
        'backlog.index' => $p(Permission::BacklogView),
        'backlog.show' => $p(Permission::BacklogView),
        'backlog.files' => $p(Permission::BacklogView),
        'backlog.quotation-approvals.approve' => $p(Permission::BacklogView, Permission::InquiriesQuotationsApprove),
        'backlog.quotation-approvals.reject' => $p(Permission::BacklogView, Permission::InquiriesQuotationsApprove),
        'backlog.quotation-approvals.withdraw' => $p(Permission::BacklogView),
        'backlog.quotation-approvals.file' => $p(Permission::BacklogView),
        'backlog.store' => $p(Permission::BacklogView, Permission::BacklogCreate),
        'backlog.update' => $p(Permission::BacklogView, Permission::BacklogEdit),
        'backlog.cancel' => $p(Permission::BacklogView, Permission::BacklogCancel),
        'backlog.scope' => $p(Permission::BacklogView, Permission::BacklogScope),
        'backlog.hand-off' => $p(Permission::BacklogView, Permission::BacklogAssign),
        'backlog.schedules.store' => $p(Permission::BacklogView, Permission::BacklogSchedulePropose),
        'backlog.schedules.approve' => $p(Permission::BacklogView, Permission::BacklogScheduleApprove),
        'backlog.schedules.reject' => $p(Permission::BacklogView, Permission::BacklogScheduleApprove),
        'backlog.process' => $p(Permission::BacklogView, Permission::BacklogStatusProcess),
        'backlog.status' => $p(Permission::BacklogView),
        // A walk-in's inquiry: who may add whom is InquiryPolicy::assign()'s; deciding it is marketing's.
        'inquiries.handlers.store' => $p(Permission::InquiriesView),
        // The admin alone, by InquiryPolicy::reassignStaff() (InquiryReassignmentTest).
        'inquiries.staff.reassign' => $p(Permission::InquiriesView),
        'inquiries.decision' => $p(Permission::InquiriesView, Permission::LeadsUpdate),
        'leads.index' => $p(Permission::LeadsView),
        'leads.inquiries.status' => $p(Permission::LeadsUpdate),
        'leads.update' => $p(Permission::LeadsUpdate),
        'schedule.index' => $p(Permission::ScheduleView),
        'schedule.book' => $p(Permission::ScheduleView, Permission::ScheduleCreate),
        'schedule.book.store' => $p(Permission::ScheduleCreate),
        'schedule.book.accounts' => $p(Permission::ScheduleView, Permission::ScheduleCreate),
        'schedule.edit' => $p(Permission::ScheduleView, Permission::ScheduleUpdate),
        'schedule.update' => $p(Permission::ScheduleUpdate),
        'schedule.cancel' => $p(Permission::ScheduleCancel),
        'schedule.assign' => $p(Permission::ScheduleAssign),
        'schedule.confirm' => $p(Permission::ScheduleConfirm),
        'schedule.decline' => $p(Permission::ScheduleConfirm),
        'schedule.clash' => $p(Permission::ScheduleConfirm),
        'schedule.serve' => $p(Permission::ScheduleAttend),
        'schedule.no-show' => $p(Permission::ScheduleAttend),
        'schedule.sales' => $p(Permission::ScheduleView, Permission::ScheduleAssign),
        'inbox.index' => $messages,
        'inbox.people' => $p(Permission::MessagesView, Permission::ConversationsCreate),
        'inbox.groups.store' => $p(Permission::MessagesView, Permission::ConversationsCreate),
        'inbox.walk-in-inquiries' => $p(Permission::MessagesView, Permission::ConversationsCreate),
        'inbox.groups.walk-in.store' => $p(Permission::MessagesView, Permission::ConversationsCreate),
        'inbox.messages.update' => $messages,
        'inbox.messages.destroy' => $messages,
        'inbox.attachments.show' => $messages,
        'inbox.thread' => $messages,
        'inbox.message' => $messages,
        'inbox.send' => $messages,
        'inbox.typing' => $messages,
        'inbox.read' => $messages,
        'inbox.delivered' => $messages,
        'inbox.claim' => $messages,
        'inbox.info' => $messages,
        'inbox.info.attachments' => $messages,
        'inbox.mute' => $messages,
        'inbox.members.index' => $messages,
        'inbox.members.store' => $messages,
        'dashboard.brands.index' => $p(Permission::BrandsView),
        'dashboard.brands.store' => $p(Permission::BrandsView, Permission::BrandsCreate),
        'dashboard.brands.update' => $p(Permission::BrandsView, Permission::BrandsUpdate),
        'dashboard.brands.archive' => $p(Permission::BrandsView, Permission::BrandsArchive),
        'products.index' => $p(Permission::ProductsView),
        'services.index' => $p(Permission::ServicesView),
        'dashboard.services.store' => $p(Permission::ServicesView, Permission::ServicesCreate),
        'dashboard.services.update' => $p(Permission::ServicesView, Permission::ServicesUpdate),
        'dashboard.services.status' => $p(Permission::ServicesView, Permission::ServicesUpdate),
        'dashboard.services.archive' => $p(Permission::ServicesView, Permission::ServicesArchive),
        'dashboard.services.lists.index' => $p(Permission::ServicesView),
        'dashboard.services.lists.store' => $p(Permission::ServicesView, Permission::ServicesCreate),
        'dashboard.services.lists.update' => $p(Permission::ServicesView, Permission::ServicesUpdate),
        'dashboard.services.lists.status' => $p(Permission::ServicesView, Permission::ServicesUpdate),
        'dashboard.services.lists.archive' => $p(Permission::ServicesView, Permission::ServicesArchive),
        'accounts.index' => $p(Permission::AccountsView),
        'accounts.store' => $p(Permission::AccountsView, Permission::AccountsCreate),
        'accounts.update' => $p(Permission::AccountsView, Permission::AccountsUpdate),
        'accounts.status' => $p(Permission::AccountsView, Permission::AccountsUpdate),
        'accounts.reset-password' => $p(Permission::AccountsView, Permission::AccountsUpdate),
        'accounts.archive' => $p(Permission::AccountsView, Permission::AccountsArchive),
        'showcases.index' => $p(Permission::ShowcasesView),
        'dashboard.showcases.store' => $p(Permission::ShowcasesView, Permission::ShowcasesCreate),
        'dashboard.showcases.update' => $p(Permission::ShowcasesView, Permission::ShowcasesUpdate),
        'dashboard.showcases.archive' => $p(Permission::ShowcasesView, Permission::ShowcasesArchive),
        'dashboard.products.stones.store' => $p(Permission::ProductsView, Permission::ProductsCreate),
        'dashboard.products.stones.update' => $p(Permission::ProductsView, Permission::ProductsUpdate),
        'dashboard.products.stones.status' => $p(Permission::ProductsView, Permission::ProductsUpdate),
        'dashboard.products.stones.archive' => $p(Permission::ProductsView, Permission::ProductsArchive),
        'dashboard.products.furniture.store' => $p(Permission::ProductsView, Permission::ProductsCreate),
        'dashboard.products.furniture.update' => $p(Permission::ProductsView, Permission::ProductsUpdate),
        'dashboard.products.furniture.status' => $p(Permission::ProductsView, Permission::ProductsUpdate),
        'dashboard.products.furniture.archive' => $p(Permission::ProductsView, Permission::ProductsArchive),
        'dashboard.products.lists.index' => $p(Permission::ProductsView),
        'dashboard.products.lists.store' => $p(Permission::ProductsView, Permission::ProductsCreate),
        'dashboard.products.lists.update' => $p(Permission::ProductsView, Permission::ProductsUpdate),
        'dashboard.products.lists.status' => $p(Permission::ProductsView, Permission::ProductsUpdate),
        'dashboard.products.lists.archive' => $p(Permission::ProductsView, Permission::ProductsArchive),
        'profile.show' => $p(Permission::ProfileView),
        'profile.settings' => $p(Permission::ProfileView),
        'profile.edit' => $p(Permission::ProfileView),
        'profile.update' => $p(Permission::ProfileView),
        // A client's photo; ProfilePhotoRequest refuses staff on top of this.
        'profile.photo.update' => $p(Permission::ProfileView),
        'profile.photo.destroy' => $p(Permission::ProfileView),
        'email-preferences.update' => $p(Permission::ProfileView),
        'social.google.connect' => $p(Permission::ProfileView),
        'social.google.disconnect' => $p(Permission::ProfileView),
        'profile.destroy' => $p(Permission::ProfileView),
        'security.edit' => $p(Permission::ProfileView),
        'user-password.update' => $p(Permission::ProfileView),
        'profile.addresses.index' => $p(Permission::ProfileView, Permission::ProfileAddressesView),
        'profile.addresses.store' => $p(Permission::ProfileView, Permission::ProfileAddressesView),
        'profile.addresses.update' => $p(Permission::ProfileView, Permission::ProfileAddressesView),
        'profile.addresses.default' => $p(Permission::ProfileView, Permission::ProfileAddressesView),
        'profile.addresses.destroy' => $p(Permission::ProfileView, Permission::ProfileAddressesView),
        'profile.schedule' => $p(Permission::ProfileView, Permission::ProfileScheduleView),
        'profile.schedule.book' => $p(Permission::ProfileView, Permission::ProfileScheduleView, Permission::ScheduleCreate),
        'profile.schedule.edit' => $p(Permission::ProfileView, Permission::ProfileScheduleView, Permission::ScheduleUpdate),
        // The bell: every signed-in user has one.
        'notifications.index' => [],
        'notifications.read-all' => [],
        'notifications.open' => [],
        // The address picker's place searches: any signed-in user.
        'ph.regions' => [],
        'ph.provinces' => [],
        'ph.cities' => [],
        'ph.barangays' => [],
        'ph.postal-codes' => [],
        'ph.resolve' => [],
    ];

    expect(pageRoutes()->mapWithKeys(fn (RoutingRoute $route) => [$route->getName() => guardsFor($route->getName())])->all())
        ->toEqual($expected);
});

test('lets only the two details pages, and the inquiry\'s files, open on either of two permissions', function () {
    // `can_any` widens a guard, so every route that takes it is named here.
    $alternatives = pageRoutes()
        ->filter(fn (RoutingRoute $route) => collect(permissionGuardsFor($route->getName()))->contains('alternatives', true))
        ->map(fn (RoutingRoute $route) => $route->getName())
        ->sort()
        ->values()
        ->all();

    expect($alternatives)->toBe(['home.show', 'inquiry.files.show', 'inquiry.show']);
});

test('opens to each role exactly the pages its matrix entry grants', function (string $role) {
    // The catalogue binds its product before checking the permission, so the
    // products have to exist for a refusal to be what this walk is checking.
    Storage::fake(config('filesystems.public_disk'));
    $this->seed([StoneSeeder::class, ShowcaseCategorySeeder::class, ShowcaseSeeder::class, FurnitureSeeder::class]);

    $user = User::factory()->role($role)->create();

    // The details pages look an inquiry up by reference, scoped to the signed-in
    // client or to the inquiries staff read, so the reader is given one they read.
    $reference = null;

    if (guardsAllow($role, 'quote.show') || guardsAllow($role, 'inquiry.show')) {
        seedInquiryCatalog();
        // Won, so accounting and logistics may be assigned to it (the inquiry_handlers trigger).
        $inquiry = makeInquiry($user, attributes: ['sales_status' => SalesStatus::Won]);
        letStaffRead($inquiry, $user);
        $reference = $inquiry->reference;
    }

    foreach (workspacePages() as $name => $parameters) {
        if ($reference !== null && in_array($name, ['quote.show', 'inquiry.show'], true)) {
            $parameters = ['reference' => $reference];
        }

        $this->actingAs($user)
            ->get(route($name, $parameters))
            ->assertStatus(guardsAllow($role, $name) ? 200 : 403);
    }
})->with(Role::names());

test('sends a guest to log in and an unverified user to verify', function () {
    foreach (workspacePages() as $name => $parameters) {
        $this->get(route($name, $parameters))->assertRedirect(route('login'));
    }

    $this->actingAs(User::factory()->unverified()->role(Role::Client)->create())
        ->get(route('quote.index'))
        ->assertRedirect(route('verification.notice'));
});

test('lands each role on a page it can open, and the rest on the default', function (string $role) {
    $landing = match ($role) {
        Role::Client->value => '/dashboard/home',
        Role::ServiceCoordinator->value => '/dashboard/backlog',
        default => '/dashboard/insight',
    };
    $user = User::factory()->role($role)->create();

    $this->actingAs($user)->get(route('dashboard'))->assertRedirect($landing);
    $this->actingAs($user)->get($landing)->assertOk();

    // A role missing from the config, and a user with no role, land on the default.
    config()->set('roles.redirects', array_diff_key(config('roles.redirects'), [$role => null]));
    $this->actingAs($user)->get(route('dashboard'))->assertRedirect(config('roles.default'));

    $user->syncRoles([]);
    $this->actingAs($user->fresh())->get(route('dashboard'))->assertRedirect(config('roles.default'));
})->with(Role::names());

test('shows a guest the landing page at the root and sends a signed-in user on to their role home', function (string $role) {
    $this->get(route('home'))->assertOk();

    $this->actingAs(User::factory()->role($role)->create())
        ->get(route('home'))
        ->assertRedirect(route('dashboard'));
})->with([Role::Client->value, Role::Sales->value]);

test('matches the stepper ahead of the details route under it', function (string $stepper, string $details) {
    // `{reference}` matches the word `inquire` too: only registration order
    // keeps the stepper from being swallowed by the details page.
    expect(route($stepper))->toBe(route($details, 'inquire'));

    $this->actingAs(User::factory()->role(Role::Admin)->create())
        ->get(route($stepper))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('inquire'));
})->with([
    ['quote.inquire', 'quote.show'],
    ['inquiry.inquire', 'inquiry.show'],
]);

test('refuses a reader without the permission alike for a profile that exists and one that does not', function () {
    $this->seed([StoneSeeder::class, ShowcaseCategorySeeder::class, ShowcaseSeeder::class]);
    $technical = User::factory()->role(Role::Technical)->create();

    foreach ([
        ['home.show', ['slug' => 'ginza-one']],
        ['home.show', ['slug' => 'no-such-showcase']],
        ['saved.show', ['stone' => 'arctic-pink']],
        ['saved.show', ['stone' => 'no-such-stone']],
        ['saved.showcase', ['stone' => 'arctic-pink', 'showcase' => 'ginza-one']],
        ['saved.showcase', ['stone' => 'arctic-pink', 'showcase' => 'no-such-showcase']],
    ] as [$name, $parameters]) {
        $this->actingAs($technical)->get(route($name, $parameters))->assertForbidden();
    }
});

test('refuses the settings actions before validating anything', function () {
    $user = User::factory()->create();
    $user->syncRoles([]);

    $this->actingAs($user)->patch(route('profile.update'), ['name' => 'Renamed'])->assertForbidden();
    $this->actingAs($user)->put(route('user-password.update'))->assertForbidden();
});

test('answers a forbidden page with the forbidden page, as a page, an Inertia visit or JSON', function () {
    $client = User::factory()->role(Role::Client)->create();

    $this->actingAs($client)
        ->get(route('accounts.index'))
        ->assertForbidden()
        ->assertInertia(fn (Assert $page) => $page->component('forbidden'));

    $this->actingAs($client)
        ->get(route('accounts.index'), [
            'X-Inertia' => 'true',
            'X-Inertia-Version' => (string) app(HandleInertiaRequests::class)->version(Request::create('/')),
            'X-Requested-With' => 'XMLHttpRequest',
        ])
        ->assertForbidden()
        ->assertHeader('X-Inertia', 'true')
        ->assertJsonPath('component', 'forbidden');

    $this->actingAs($client)
        ->getJson(route('accounts.index'))
        ->assertForbidden()
        ->assertJsonStructure(['message']);
});
