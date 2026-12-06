<?php

use App\Enums\Role;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role as RoleModel;
use Spatie\Permission\PermissionRegistrar;

/**
 * The service coordinator's own Insight page (once called Overview, so its
 * permission is still `overview.view`), on a live database without seeding.
 *
 * The role is only given the one permission (givePermissionTo), never synced,
 * so nothing else it holds is touched. A database whose role does not exist
 * yet gets it, with this grant, from the seeder.
 */
return new class extends Migration
{
    private const PERMISSION = 'overview.view';

    public function up(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        Permission::findOrCreate(self::PERMISSION, RolePermissionSeeder::GUARD);

        self::role()?->givePermissionTo(self::PERMISSION);

        $registrar->forgetCachedPermissions();
    }

    public function down(): void
    {
        self::role()?->revokePermissionTo(self::PERMISSION);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private static function role(): ?RoleModel
    {
        return RoleModel::query()
            ->where('name', Role::ServiceCoordinator->value)
            ->where('guard_name', RolePermissionSeeder::GUARD)
            ->first();
    }
};
