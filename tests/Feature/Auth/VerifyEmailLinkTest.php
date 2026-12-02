<?php

use App\Http\Controllers\Auth\VerifyEmailLinkController;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;

/*
 * The link in the "Verify your email" email works on any device: signed up on
 * a laptop, opened on a phone, it verifies the account and signs them in
 * there. Only while the account is still unverified, and only with the
 * signed, unexpired link for the email it was sent to.
 */

function verifyLink(User $user, ?string $email = null, int $minutes = 60): string
{
    return URL::temporarySignedRoute('verification.verify', now()->addMinutes($minutes), [
        'id' => $user->getKey(),
        'hash' => sha1($email ?? $user->getEmailForVerification()),
    ]);
}

test('opened on another device, signed out, it verifies the account and signs them in there', function (): void {
    Event::fake([Verified::class]);
    $user = User::factory()->unverified()->create();

    $this->get(verifyLink($user))->assertRedirect('/dashboard?verified=1');

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
    $this->assertAuthenticatedAs($user);
    Event::assertDispatched(Verified::class);
});

test('opened on the device they signed up on, it verifies and goes on as before', function (): void {
    $user = User::factory()->unverified()->create();

    $this->actingAs($user)->get(verifyLink($user))->assertRedirect('/dashboard?verified=1');

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
    $this->assertAuthenticatedAs($user);
});

test('opened where someone else is signed in, it signs them out and the account owner in', function (): void {
    $someoneElse = User::factory()->create();
    $user = User::factory()->unverified()->create();

    $this->actingAs($someoneElse)->get(verifyLink($user))->assertRedirect('/dashboard?verified=1');

    $this->assertAuthenticatedAs($user);
});

test('once the account is verified, the same link signs no one in', function (): void {
    $user = User::factory()->create();

    $this->get(verifyLink($user))
        ->assertRedirect(route('login'))
        ->assertSessionHas('status', VerifyEmailLinkController::ALREADY_VERIFIED);

    $this->assertGuest();
});

test('a deactivated account is verified but not signed in', function (): void {
    $user = User::factory()->unverified()->inactive()->create();

    $this->get(verifyLink($user))
        ->assertRedirect(route('login'))
        ->assertSessionHas('status', VerifyEmailLinkController::VERIFIED_SIGN_IN);

    expect($user->fresh()->hasVerifiedEmail())->toBeTrue();
    $this->assertGuest();
});

test('an account with two-factor on is asked its code first', function (): void {
    $user = User::factory()->unverified()->withTwoFactor()->create();

    $this->get(verifyLink($user))
        ->assertRedirect(route('two-factor.login'))
        ->assertSessionHas('login.id', $user->getKey());

    $this->assertGuest();
});

test('a link that is expired, tampered with or for another email does nothing', function (string $case): void {
    $user = User::factory()->unverified()->create();

    $link = match ($case) {
        'expired' => verifyLink($user, minutes: -1),
        'tampered' => verifyLink($user).'x',
        'another email' => verifyLink($user, email: 'someone-else@example.com'),
    };

    $this->get($link)->assertForbidden();

    expect($user->fresh()->hasVerifiedEmail())->toBeFalse();
    $this->assertGuest();
})->with(['expired', 'tampered', 'another email']);
