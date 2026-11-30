<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Stamps when a signed-in user was last using the portal (`users.last_seen_at`),
 * for the Inbox's "Last seen" line. At most once a minute, so a page polling
 * or a burst of requests writes once, and without touching `updated_at`.
 */
class TouchLastSeen
{
    /** How long a stamp stands before the next request writes a new one. */
    public const EVERY_SECONDS = 60;

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && $user->canSignIn()
            && ($user->last_seen_at === null || $user->last_seen_at->lte(now()->subSeconds(self::EVERY_SECONDS)))) {
            $user->forceFill(['last_seen_at' => now()]);
            $user->timestamps = false;
            $user->saveQuietly();
            $user->timestamps = true;
        }

        return $next($request);
    }
}
