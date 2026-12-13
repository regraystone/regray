<?php

use App\Enums\Permission as PermissionName;
use App\Enums\Role;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role as RoleModel;
use Spatie\Permission\PermissionRegistrar;

/**
 * `inquiries.quotations.approve` to the owner and the admin (who holds every
 * permission), on a live database without seeding: every quotation sales
 * submits waits for the owner's approval.
 *
 * Given only (givePermissionTo), never synced, so nothing else the role holds
 * is touched. A role that does not exist yet gets it from the seeder.
 */
return new class extends Migration
{
    public function up(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        Permission::findOrCreate(PermissionName::InquiriesQuotationsApprove->value, RolePermissionSeeder::GUARD);

        foreach ([Role::Owner, Role::Admin] as $role) {
            self::role($role)?->givePermissionTo(PermissionName::InquiriesQuotationsApprove->value);
        }

        $registrar->forgetCachedPermissions();
    }

    public function down(): void
    {
        foreach ([Role::Owner, Role::Admin] as $role) {
            self::role($role)?->revokePermissionTo(PermissionName::InquiriesQuotationsApprove->value);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private static function role(Role $role): ?RoleModel
    {
        return RoleModel::query()
            ->where('name', $role->value)
            ->where('guard_name', RolePermissionSeeder::GUARD)
            ->first();
    }
};
