<?php

use App\Enums\Permission as PermissionName;
use App\Enums\Role;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Database\Migrations\Migration;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role as RoleModel;
use Spatie\Permission\PermissionRegistrar;

/**
 * The AI Assistant, on a live database without seeding: `assistant.use` to
 * admin, owner and sales, `assistant.manage` to the admin alone.
 *
 * Each role is only given the permissions (givePermissionTo), never synced,
 * so nothing else it holds is touched. A role that does not exist yet gets
 * them from the seeder.
 */
return new class extends Migration
{
    /** @var array<string, array<int, PermissionName>> */
    private const GRANTS = [
        'admin' => [PermissionName::AssistantUse, PermissionName::AssistantManage],
        'owner' => [PermissionName::AssistantUse],
        'sales' => [PermissionName::AssistantUse],
    ];

    public function up(): void
    {
        $registrar = app(PermissionRegistrar::class);
        $registrar->forgetCachedPermissions();

        foreach ([PermissionName::AssistantUse, PermissionName::AssistantManage] as $permission) {
            Permission::findOrCreate($permission->value, RolePermissionSeeder::GUARD);
        }

        foreach (self::GRANTS as $role => $permissions) {
            self::role($role)?->givePermissionTo(array_map(fn (PermissionName $p) => $p->value, $permissions));
        }

        $registrar->forgetCachedPermissions();
    }

    public function down(): void
    {
        foreach (self::GRANTS as $role => $permissions) {
            foreach ($permissions as $permission) {
                self::role($role)?->revokePermissionTo($permission->value);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    private static function role(string $name): ?RoleModel
    {
        return RoleModel::query()
            ->where('name', Role::from($name)->value)
            ->where('guard_name', RolePermissionSeeder::GUARD)
            ->first();
    }
};
