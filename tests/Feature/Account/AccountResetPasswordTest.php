<?php

use App\Enums\AuditEvent;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\User;
use App\Services\AccountService;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

/*
 * Reset password on the Accounts page: a staff account's password goes back
 * to the temporary one, which its holder must change on their next sign-in.
 */

beforeEach(function (): void {
    $this->seed(RolePermissionSeeder::class);
    $this->admin = User::factory()->role(Role::Admin)->create();
});

it('puts a staff account back on the temporary password and signs them out', function (): void {
    config(['session.driver' => 'database']);

    $staff = User::factory()->role(Role::Sales)->create(['password' => Hash::make('Their-Own-Pass-1')]);
    $staff->forceFill(['must_change_password' => false, 'password_changed_at' => now(), 'remember_token' => 'old-token'])->save();
    DB::table('sessions')->insert(['id' => 'their-session', 'user_id' => $staff->id, 'payload' => '', 'last_activity' => time()]);

    $this->actingAs($this->admin)
        ->post(route('accounts.reset-password', $staff->id))
        ->assertSessionHasNoErrors()
        ->assertInertiaFlash('toast.type', 'success');

    $staff->refresh();

    expect(Hash::check('Regray100$', $staff->password))->toBeTrue()
        ->and($staff->must_change_password)->toBeTrue()
        ->and($staff->password_changed_at)->toBeNull()
        ->and($staff->remember_token)->not->toBe('old-token')
        ->and(DB::table('sessions')->where('user_id', $staff->id)->exists())->toBeFalse()
        ->and(AuditLog::query()->where('event', AuditEvent::PasswordReset->value)->where('auditable_id', $staff->id)->exists())->toBeTrue();
});

it('shows the account as on the temporary password again', function (): void {
    $staff = User::factory()->role(Role::Sales)->create();
    $staff->forceFill(['must_change_password' => false])->save();

    $this->actingAs($this->admin)->post(route('accounts.reset-password', $staff->id));

    $this->actingAs($this->admin)
        ->get(route('accounts.index'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('accounts.data.0.id', $staff->id)
            ->where('accounts.data.0.mustChangePassword', true));
});

it('does not reset your own password here', function (): void {
    $staff = User::factory()->role(Role::Owner)->create(['password' => Hash::make('Their-Own-Pass-1')]);

    expect(fn () => app(AccountService::class)->resetPassword($staff, $staff, null, null))
        ->toThrow(ValidationException::class);

    expect(Hash::check('Their-Own-Pass-1', $staff->refresh()->password))->toBeTrue();
});

it('does not find an admin\'s or a client\'s account', function (Role $role): void {
    $user = User::factory()->role($role)->create(['password' => Hash::make('Their-Own-Pass-1')]);

    $this->actingAs($this->admin)
        ->post(route('accounts.reset-password', $user->id))
        ->assertNotFound();

    expect(Hash::check('Their-Own-Pass-1', $user->refresh()->password))->toBeTrue();
})->with([Role::Admin, Role::Client]);

it('is refused to someone who may not edit accounts', function (): void {
    $sales = User::factory()->role(Role::Sales)->create();
    $staff = User::factory()->role(Role::Technical)->create(['password' => Hash::make('Their-Own-Pass-1')]);

    $this->actingAs($sales)
        ->post(route('accounts.reset-password', $staff->id))
        ->assertForbidden();

    expect(Hash::check('Their-Own-Pass-1', $staff->refresh()->password))->toBeTrue();
});
