<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Laravel\Fortify\Contracts\VerifyEmailResponse;
use Laravel\Fortify\Features;
use Symfony\Component\HttpFoundation\Response;

/**
 * The link in the "Verify your email" email, opened on any device: on the
 * one the account was made on, or another (signed up on a laptop, opened on
 * a phone). Fortify's own needs the visitor signed in already, so on another
 * device it only showed Sign in and verified nothing.
 *
 * The link is signed and expires (auth.verification.expire), and carries a
 * hash of the email it was sent to, so it proves the visitor reads that
 * inbox: it verifies the account and signs them in on that device, as the
 * Sign In form would (an account deactivated on the Accounts page is refused;
 * one with two-factor on is asked its code first). Only while the account is
 * still unverified: once it is, the same link no longer signs anyone in, so a
 * forwarded or old email is no way in. The device the account was made on
 * moves on by itself (the verify page checks).
 */
class VerifyEmailLinkController extends Controller
{
    public const ALREADY_VERIFIED = 'Your email is already verified. Sign in to continue.';

    public const VERIFIED_SIGN_IN = 'Your email is verified. Sign in to continue.';

    public function __invoke(Request $request, string $id, string $hash): Response
    {
        $user = User::query()->find($id);

        if ($user === null || ! hash_equals(sha1($user->getEmailForVerification()), $hash)) {
            abort(403);
        }

        $signedInAsThem = $request->user()?->is($user) ?? false;

        if ($user->hasVerifiedEmail()) {
            return $signedInAsThem
                ? app(VerifyEmailResponse::class)->toResponse($request)
                : $this->toSignIn(self::ALREADY_VERIFIED);
        }

        if ($user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        if ($signedInAsThem) {
            return app(VerifyEmailResponse::class)->toResponse($request);
        }

        return $this->signInAs($request, $user);
    }

    /** Signs them in on this device, in place of anyone signed in on it, as the Sign In form would. */
    private function signInAs(Request $request, User $user): Response
    {
        if (Auth::check()) {
            Auth::guard('web')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();
        }

        if (! $user->canSignIn()) {
            return $this->toSignIn(self::VERIFIED_SIGN_IN);
        }

        if (Features::enabled(Features::twoFactorAuthentication()) && $user->hasEnabledTwoFactorAuthentication()) {
            $request->session()->put(['login.id' => $user->getKey(), 'login.remember' => false]);

            return redirect()->route('two-factor.login');
        }

        Auth::login($user);
        $request->session()->regenerate();

        return app(VerifyEmailResponse::class)->toResponse($request);
    }

    private function toSignIn(string $status): RedirectResponse
    {
        return redirect()->route('login')->with('status', $status);
    }
}
