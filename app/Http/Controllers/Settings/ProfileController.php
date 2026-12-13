<?php

namespace App\Http\Controllers\Settings;

use App\Actions\Profile\ProfileSummaryAction;
use App\Actions\Profile\UpdateClientCompanyAction;
use App\Enums\SocialProvider;
use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\ProfileDeleteRequest;
use App\Http\Requests\Settings\ProfileUpdateRequest;
use App\Services\AccountDeletionService;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Inertia\Inertia;
use Inertia\Response;

class ProfileController extends Controller
{
    /**
     * Show the Profile hub.
     *
     * Not a form: this is the page the sidebar and the header dropdown point at,
     * and it lists the doors this reader has. Which of them are drawn is decided
     * in the front end from the shared `auth.permissions` prop, the same way the
     * sidebar decides what to hide. The summary adds the reader's phone and
     * company and the figures beside the doors (ProfileSummaryAction).
     *
     * Placeholder doors (Payment, Warranties, Loyalty & Rewards and
     * Report a Bug) are UI stubs that display a "coming soon" toast when clicked.
     */
    public function show(Request $request, ProfileSummaryAction $summary): Response
    {
        return Inertia::render('profile/index', [
            'summary' => $summary->execute($request->user()),
        ]);
    }

    /**
     * Show the Settings hub.
     *
     * Like the Profile hub, a list of doors: Account & Security, Help & Support
     * (coming soon), Switch account and Log out. Every reader of the profile has
     * all four, so there is nothing to pass.
     */
    public function settings(): Response
    {
        return Inertia::render('profile/settings');
    }

    /**
     * Show the user's Account & Security page.
     *
     * The name, email, security and delete-account settings, which is what the
     * old /profile page showed and what it still shows, and for a client the
     * company they gave (optional; staff have no profile to keep one).
     */
    public function edit(Request $request, AccountDeletionService $accountDeletion): Response
    {
        $google = $request->user()->socialAccounts()->where('provider', SocialProvider::Google)->first();
        $deletion = $accountDeletion->check($request->user());

        return Inertia::render('profile/account-security', [
            'mustVerifyEmail' => $request->user() instanceof MustVerifyEmail,
            'company' => [
                'editable' => $request->user()->isClient(),
                'value' => $request->user()->profile?->company,
            ],
            // Staff only: a client's phone is on their profile.
            'cellularNumber' => [
                'editable' => ! $request->user()->isClient(),
                'value' => $request->user()->cellular_number,
            ],
            'status' => $request->session()->get('status'),
            'google' => [
                'available' => SocialProvider::Google->isConfigured(),
                // The Google account's email when connected, null when not.
                'connectedEmail' => $google?->email,
                'connected' => $google !== null,
            ],
            'socialNotice' => $request->session()->get('socialNotice'),
            'emailPreferences' => [
                'marketingEmails' => $request->user()->wantsMarketingEmails(),
                'termsAcceptedAt' => $request->user()->terms_accepted_at?->toIso8601String(),
                'termsVersion' => config('legal.terms_version'),
            ],
            // Whether Delete account can go ahead, and if not, what holds it.
            'accountDeletion' => $deletion,
        ]);
    }

    /**
     * Update the user's profile information: their name and email, a
     * client's company (UpdateClientCompanyAction) and a staff member's
     * cellular number.
     */
    public function update(ProfileUpdateRequest $request, UpdateClientCompanyAction $updateCompany): RedirectResponse
    {
        $request->user()->fill($request->safe()->only(['name', 'email']));

        if (! $request->user()->isClient() && $request->has('cellular_number')) {
            $number = trim((string) $request->validated('cellular_number'));
            $request->user()->cellular_number = $number === '' ? null : $number;
        }

        if ($request->user()->isDirty('email')) {
            $request->user()->email_verified_at = null;
        }

        $request->user()->save();

        $updateCompany->execute($request->user(), $request->validated('company'));

        Inertia::flash('toast', ['type' => 'success', 'message' => __('Profile updated.')]);

        return to_route('profile.edit');
    }

    /**
     * Delete the user's account, once the password is confirmed.
     *
     * An account the studio's records still point to is kept, and the reader
     * stays signed in and is told why on the form (`account`), in plain
     * words (AccountDeletionService). Only a deleted account is signed out.
     */
    public function destroy(ProfileDeleteRequest $request, AccountDeletionService $accountDeletion): RedirectResponse
    {
        $user = $request->user();

        $refusal = $accountDeletion->delete($user);

        if ($refusal !== null) {
            return back()->withErrors(['account' => $refusal]);
        }

        // Not logout(): it renews the remember token by saving the user, which
        // would write the deleted account back.
        Auth::logoutCurrentDevice();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/');
    }
}
