<?php

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Collection;
use Inertia\Testing\AssertableInertia as Assert;
use Spatie\Permission\Models\Permission as PermissionModel;
use Spatie\Permission\Models\Role as RoleModel;
use Spatie\Permission\PermissionRegistrar;

/*
 * The permission matrix as the product states it, written out here rather than
 * read from RolePermissionSeeder::MATRIX, so a grant cannot be widened by
 * editing the seeder alone. WorkspacePagesTest checks the routes against it.
 */

beforeEach(function () {
    $this->seed(RolePermissionSeeder::class);
});

dataset('the permission matrix', function () {
    $p = fn (Permission ...$permissions): array => array_map(fn (Permission $permission) => $permission->value, $permissions);

    return [
        'client' => [Role::Client->value, $p(
            Permission::HomeView, Permission::HomeStoneView, Permission::HomeShowcasesView,
            Permission::SavedView, Permission::SavedStoneView, Permission::SavedShowcasesView, Permission::SavedManage,
            Permission::QuotationsView, Permission::InquiriesCreate,
            Permission::MessagesView,
            Permission::ProfileView, Permission::ProfileScheduleView, Permission::ProfileAddressesView, Permission::ScheduleCreate,
            // Their own bookings only (SchedulePolicy); never assign, confirm or mark how it went.
            Permission::ScheduleUpdate, Permission::ScheduleCancel,
        )],
        // The super-admin holds every permission.
        'admin' => [Role::Admin->value, Permission::names()],
        'owner' => [Role::Owner->value, $p(
            Permission::OverviewView, Permission::SalesView, Permission::InquiriesView,
            Permission::ScheduleView, Permission::MessagesView, Permission::ProfileView,
            // Reads the Backlog, may change a closed inquiry's coordinator, and
            // stands in for the coordinator and the sales handler.
            Permission::BacklogView, Permission::InquiriesCoordinator,
            Permission::BacklogCreate, Permission::BacklogEdit, Permission::BacklogCancel, Permission::BacklogScope,
            Permission::BacklogAssign, Permission::BacklogScheduleApprove, Permission::BacklogStatusSales,
        )],
        // The owner without the Sales page: inquiries and visits to view, and the chats.
        'inspector' => [Role::Inspector->value, $p(
            Permission::OverviewView, Permission::InquiriesView,
            Permission::ScheduleView, Permission::MessagesView, Permission::ProfileView,
            Permission::BacklogView,
        )],
        'marketing' => [Role::Marketing->value, $p(
            Permission::OverviewView, Permission::InquiriesView, Permission::InquiriesCreate, Permission::InquiriesEdit,
            // Inquiries for clients with an account, returning customers included, under their lead; sales has walk-ins only.
            Permission::InquiriesCreatePlatform,
            Permission::LeadsView, Permission::LeadsUpdate,
            // Marketing books, changes and assigns appointments to sales; sales marks how they went.
            Permission::ScheduleView, Permission::ScheduleCreate,
            Permission::ScheduleUpdate, Permission::ScheduleCancel, Permission::ScheduleAssign,
            Permission::MessagesView, Permission::ConversationsCreate, Permission::SupportClaim,
            Permission::ProfileView,
        )],
        'sales' => [Role::Sales->value, $p(
            Permission::OverviewView, Permission::InquiriesView, Permission::InquiriesCreate, Permission::InquiriesEdit,
            Permission::InquiriesStatusSales,
            // Decides a back job's scope and quotes one out of it.
            Permission::BacklogView, Permission::BacklogScope, Permission::BacklogStatusSales,
            // Sales books nothing: it confirms or declines what it is assigned, and marks how it went.
            Permission::ScheduleView, Permission::ScheduleConfirm, Permission::ScheduleAttend,
            Permission::MessagesView, Permission::ProfileView,
        )],
        'accounting' => [Role::Accounting->value, $p(
            Permission::OverviewView, Permission::SalesView, Permission::InquiriesView, Permission::InquiriesStatusPayment,
            Permission::BacklogView, Permission::BacklogStatusPayment,
            // The visits of the inquiries it is assigned to, read-only.
            Permission::ScheduleView,
            Permission::MessagesView, Permission::ProfileView,
        )],
        'technical' => [Role::Technical->value, $p(
            Permission::OverviewView, Permission::InquiriesView,
            // They view the visits of their inquiries; booking is marketing's.
            Permission::ScheduleView,
            Permission::MessagesView, Permission::ProfileView,
        )],
        'logistics' => [Role::Logistics->value, $p(
            Permission::OverviewView, Permission::InquiriesView, Permission::InquiriesStatusProcess,
            // Picks the coordinator of an inquiry it closed, or one closed before coordinators.
            Permission::InquiriesCoordinator,
            // Schedules a back job given to it, and does the work.
            Permission::BacklogView, Permission::BacklogSchedulePropose, Permission::BacklogStatusProcess,
            Permission::ScheduleView,
            Permission::MessagesView, Permission::ProfileView,
        )],
        // Closed inquiries and their back jobs, and its own Insight.
        'service_coordinator' => [Role::ServiceCoordinator->value, $p(
            Permission::OverviewView, Permission::InquiriesView, Permission::ScheduleView, Permission::MessagesView, Permission::ProfileView,
            Permission::BacklogView, Permission::BacklogCreate, Permission::BacklogEdit, Permission::BacklogCancel,
            Permission::BacklogAssign, Permission::BacklogScheduleApprove,
        )],
    ];
});

test('grants each role exactly its permissions, once each, and shares them with the page', function (string $role, array $permissions) {
    $granted = RolePermissionSeeder::MATRIX[$role];

    expect($granted)->toEqualCanonicalizing($permissions)
        ->and($granted)->toBe(array_values(array_unique($granted)));

    // The sidebar and every permission check on the page read this prop.
    $this->actingAs(User::factory()->role($role)->create())
        ->get(route('profile.edit'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.roles', [$role])
            ->where('auth.permissions', fn (Collection $shared) => $shared->sort()->values()->all() === collect($permissions)->sort()->values()->all())
        );
})->with('the permission matrix');

test('covers every role in the enum', function () {
    expect(array_keys(RolePermissionSeeder::MATRIX))->toEqualCanonicalizing(Role::names());
});

test('seeds exactly the roles and permissions the enums declare, and leaves every grant alone when run again', function () {
    $grants = fn () => RoleModel::with('permissions')->get()
        ->mapWithKeys(fn (RoleModel $role) => [$role->name => $role->permissions->pluck('name')->sort()->values()->all()])
        ->all();

    $before = $grants();
    $this->seed(RolePermissionSeeder::class);

    expect(PermissionModel::pluck('name')->all())->toEqualCanonicalizing(Permission::names())
        ->and(RoleModel::pluck('name')->all())->toEqualCanonicalizing(Role::names())
        ->and($grants())->toEqual($before);
});

test('creates the inspector role with its permissions on a database that is migrated but not seeded', function () {
    RoleModel::query()->delete();
    PermissionModel::query()->delete();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    (require database_path('migrations/2026_12_03_135824_create_inspector_role.php'))->up();

    expect(RoleModel::pluck('name')->all())->toBe([Role::Inspector->value])
        ->and(RoleModel::findByName(Role::Inspector->value, RolePermissionSeeder::GUARD)->permissions->pluck('name')->all())
        ->toEqualCanonicalizing(RolePermissionSeeder::MATRIX[Role::Inspector->value]);
});

test('creates the service coordinator role and gives each existing role only its new backlog grants', function () {
    // A live database as it stands before this migration: the roles and their
    // grants as they were, with one grant an admin changed by hand.
    RoleModel::findByName(Role::ServiceCoordinator->value, RolePermissionSeeder::GUARD)->delete();
    PermissionModel::query()->where('name', 'like', 'backlog.%')->orWhere('name', Permission::InquiriesCoordinator->value)->delete();
    RoleModel::findByName(Role::Technical->value, RolePermissionSeeder::GUARD)->givePermissionTo(Permission::SalesView->value);
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    $grants = fn (Role $role): array => RoleModel::findByName($role->value, RolePermissionSeeder::GUARD)->permissions()->pluck('name')->sort()->values()->all();
    $technicalBefore = $grants(Role::Technical);

    (require database_path('migrations/2026_12_04_000001_create_service_coordinator_role.php'))->up();
    // As a live database runs it next: the coordinator's Insight.
    (require database_path('migrations/2026_12_06_000002_grant_insight_to_service_coordinator.php'))->up();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    // Every role ends as the matrix has it, except the hand-made grant, which is left alone.
    foreach (Role::cases() as $role) {
        if ($role !== Role::Technical) {
            expect($grants($role))->toEqualCanonicalizing(RolePermissionSeeder::MATRIX[$role->value]);
        }
    }

    expect($grants(Role::Technical))->toBe($technicalBefore);
});

test('gives the service coordinator its Insight and nothing else, and takes back only that', function () {
    $coordinator = RoleModel::findByName(Role::ServiceCoordinator->value, RolePermissionSeeder::GUARD);
    // As before the migration, with one grant an admin added by hand.
    $coordinator->revokePermissionTo(Permission::OverviewView->value);
    $coordinator->givePermissionTo(Permission::SalesView->value);
    app(PermissionRegistrar::class)->forgetCachedPermissions();
    $before = $coordinator->permissions()->pluck('name')->all();
    $others = fn (): array => RoleModel::query()->where('name', '!=', Role::ServiceCoordinator->value)->with('permissions')->get()
        ->mapWithKeys(fn (RoleModel $role): array => [$role->name => $role->permissions->pluck('name')->sort()->values()->all()])->all();
    $othersBefore = $others();

    $migration = require database_path('migrations/2026_12_06_000002_grant_insight_to_service_coordinator.php');
    $migration->up();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    expect($coordinator->permissions()->pluck('name')->all())->toEqualCanonicalizing([...$before, Permission::OverviewView->value])
        ->and($others())->toBe($othersBefore);

    $migration->down();
    app(PermissionRegistrar::class)->forgetCachedPermissions();

    expect($coordinator->permissions()->pluck('name')->all())->toEqualCanonicalizing($before)
        ->and($others())->toBe($othersBefore);
});

test('makes a newly registered user a client', function () {
    $this->post(route('register.store'), [
        'name' => 'Test User',
        'email' => 'test@example.com',
        'password' => 'password',
        'password_confirmation' => 'password',
        'terms' => true,
    ]);

    expect(User::where('email', 'test@example.com')->firstOrFail()->getRoleNames()->all())->toBe([Role::Client->value]);
});
