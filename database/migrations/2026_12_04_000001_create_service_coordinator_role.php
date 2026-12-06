<?php

use App\Enums\Role;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role as RoleModel;
use Spatie\Permission\PermissionRegistrar;

/**
 * The service coordinator role and the Backlog's permissions, so a live
 * database has them without seeding: the Accounts page can give the role once
 * this has run.
 *
 * The grants are written out here rather than read from
 * RolePermissionSeeder::MATRIX, so this does the same thing however the matrix
 * changes later. An existing role is only given its new permissions
 * (givePermissionTo), never synced, so nothing else it holds is touched.
 */
return new class extends Migration
{
    /** @var array<string, list<string>> */
    private const GRANTS = [
        'service_coordinator' => [
            'inquiries.view', 'schedule.view', 'messages.view', 'profile.view',
            'backlog.view', 'backlog.create', 'backlog.edit', 'backlog.cancel',
            'backlog.assign', 'backlog.schedule.approve',
        ],
        'admin' => [
            'inquiries.coordinator',
            'backlog.view', 'backlog.create', 'backlog.edit', 'backlog.cancel', 'backlog.scope',
            'backlog.assign', 'backlog.schedule.propose', 'backlog.schedule.approve',
            'backlog.status.sales', 'backlog.status.payment', 'backlog.status.process',
        ],
        'owner' => [
            'inquiries.coordinator', 'backlog.view', 'backlog.create', 'backlog.edit', 'backlog.cancel',
            'backlog.scope', 'backlog.assign', 'backlog.schedule.approve', 'backlog.status.sales',
        ],
        'inspector' => ['backlog.view'],
        'sales' => ['backlog.view', 'backlog.scope', 'backlog.status.sales'],
        'accounting' => ['backlog.view', 'backlog.status.payment'],
        'logistics' => ['inquiries.coordinator', 'backlog.view', 'backlog.schedule.propose', 'backlog.status.process'],
    ];

    public function up(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        foreach (array_unique(array_merge(...array_values(self::GRANTS))) as $permission) {
            Permission::findOrCreate($permission, RolePermissionSeeder::GUARD);
        }

        RoleModel::findOrCreate(Role::ServiceCoordinator->value, RolePermissionSeeder::GUARD);

        $registrar->forgetCachedPermissions();

        foreach (self::GRANTS as $role => $permissions) {
            // A role a database has never been seeded with is created by the
            // seeder, with its grants, when it is.
            RoleModel::query()->where('name', $role)->where('guard_name', RolePermissionSeeder::GUARD)->first()
                ?->givePermissionTo($permissions);
        }

        $registrar->forgetCachedPermissions();
    }

    public function down(): void
    {
        RoleModel::query()->where('name', Role::ServiceCoordinator->value)->where('guard_name', RolePermissionSeeder::GUARD)->delete();
        Permission::query()
            ->where('guard_name', RolePermissionSeeder::GUARD)
            ->where(fn ($query) => $query->where('name', 'like', 'backlog.%')->orWhere('name', 'inquiries.coordinator'))
            ->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
