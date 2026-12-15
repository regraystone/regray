<?php

namespace App\Http\Middleware;

use App\Services\Payments\PaymongoClient;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Lets a PayMongo webhook through only when its `Paymongo-Signature` header
 * is PayMongo's HMAC-SHA256 of the raw body, made with the webhook's secret
 * (config/services.php `paymongo.webhook_secret`), compared in constant
 * time before anything reads the body.
 *
 * The header is `t=<timestamp>,te=<test signature>,li=<live signature>`,
 * signed over "<timestamp>.<raw body>": the live signature is checked with
 * live keys and the test one with test keys. A header that is a bare
 * signature is checked against the body alone.
 *
 * The timestamp is not held to a window: PayMongo retries for hours, and a
 * replayed event can do nothing, since processing asks PayMongo for the
 * checkout itself and records a payment once (OnlinePaymentService).
 *
 * Without a webhook secret the endpoint does not exist (404).
 */
class VerifyPaymongoSignature
{
    public function __construct(
        public readonly PaymongoClient $paymongo,
    ) {}

    public function handle(Request $request, Closure $next): Response
    {
        $secret = (string) config('services.paymongo.webhook_secret');

        abort_if($secret === '', 404);

        abort_unless($this->isSigned((string) $request->header('Paymongo-Signature', ''), $request->getContent(), $secret), 403);

        return $next($request);
    }

    private function isSigned(string $header, string $body, string $secret): bool
    {
        if ($header === '') {
            return false;
        }

        if (! str_contains($header, '=')) {
            return hash_equals(hash_hmac('sha256', $body, $secret), $header);
        }

        $parts = [];

        foreach (explode(',', $header) as $part) {
            [$key, $value] = array_pad(explode('=', trim($part), 2), 2, '');
            $parts[$key] = $value;
        }

        $given = $parts[$this->paymongo->isLive() ? 'li' : 'te'] ?? '';

        return ($parts['t'] ?? '') !== ''
            && $given !== ''
            && hash_equals(hash_hmac('sha256', $parts['t'].'.'.$body, $secret), $given);
    }
}
