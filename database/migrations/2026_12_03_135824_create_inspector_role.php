<?php

use App\Enums\Role;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role as RoleModel;
use Spatie\Permission\PermissionRegistrar;

/**
 * The inspector role, with its permissions from RolePermissionSeeder::MATRIX,
 * so a live database has it without seeding: the Accounts page can give it
 * once this has run. Nothing else in the matrix is touched.
 */
return new class extends Migration
{
    public function up(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        $permissions = RolePermissionSeeder::MATRIX[Role::Inspector->value];

        foreach ($permissions as $permission) {
            Permission::findOrCreate($permission, RolePermissionSeeder::GUARD);
        }

        $registrar->forgetCachedPermissions();

        RoleModel::findOrCreate(Role::Inspector->value, RolePermissionSeeder::GUARD)->syncPermissions($permissions);

        $registrar->forgetCachedPermissions();
    }

    public function down(): void
    {
        RoleModel::query()->where('name', Role::Inspector->value)->where('guard_name', RolePermissionSeeder::GUARD)->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};
