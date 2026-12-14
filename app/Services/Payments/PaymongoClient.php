<?php

namespace App\Services\Payments;

use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * PayMongo's API, with the secret key (HTTP basic auth, the key as the user
 * name). Only the calls Regray makes: hosted checkout sessions and webhooks.
 *
 * Creating is sent with an `Idempotency-Key`, so a retried create returns
 * the checkout the first one made instead of a second. Reads are retried
 * once on a connection failure; writes never are.
 */
class PaymongoClient
{
    public function isConfigured(): bool
    {
        return filled(config('services.paymongo.secret_key'));
    }

    /** Whether the keys are live ones (sk_live_…), which charge real money. */
    public function isLive(): bool
    {
        return str_starts_with((string) config('services.paymongo.secret_key'), 'sk_live_');
    }

    /**
     * Make a hosted checkout session; returns its `data` object.
     *
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     *
     * @throws PaymongoException
     */
    public function createCheckoutSession(array $attributes, string $idempotencyKey): array
    {
        return $this->data($this->send(fn (): Response => $this->request()
            ->withHeaders(['Idempotency-Key' => $idempotencyKey])
            ->post('checkout_sessions', ['data' => ['attributes' => $attributes]])));
    }

    /**
     * A checkout session as PayMongo has it now, its payments included.
     *
     * @return array<string, mixed>
     *
     * @throws PaymongoException
     */
    public function checkoutSession(string $id): array
    {
        return $this->data($this->send(fn (): Response => $this->request()
            ->retry(2, 300, fn (\Throwable $exception): bool => $exception instanceof ConnectionException, throw: false)
            ->get('checkout_sessions/'.rawurlencode($id))));
    }

    /**
     * Expire a checkout session so it can no longer be paid. False when
     * PayMongo refuses because it is already expired, paid or being paid.
     *
     * @throws PaymongoException
     */
    public function expireCheckoutSession(string $id): bool
    {
        $response = $this->send(fn (): Response => $this->request()->post('checkout_sessions/'.rawurlencode($id).'/expire'), allowClientError: true);

        return $response->successful();
    }

    /**
     * Register the webhook PayMongo delivers to; returns its `data`, whose
     * `attributes.secret_key` is the signing secret, shown only now.
     *
     * @param  list<string>  $events
     * @return array<string, mixed>
     *
     * @throws PaymongoException
     */
    public function createWebhook(string $url, array $events): array
    {
        return $this->data($this->send(fn (): Response => $this->request()
            ->post('webhooks', ['data' => ['attributes' => ['url' => $url, 'events' => $events]]])));
    }

    private function request(): PendingRequest
    {
        return Http::baseUrl(rtrim((string) config('services.paymongo.url'), '/').'/v1')
            ->withBasicAuth((string) config('services.paymongo.secret_key'), '')
            ->acceptJson()
            ->asJson()
            ->connectTimeout(5)
            ->timeout(15);
    }

    /**
     * @param  \Closure(): Response  $call
     *
     * @throws PaymongoException
     */
    private function send(\Closure $call, bool $allowClientError = false): Response
    {
        if (! $this->isConfigured()) {
            throw new PaymongoException('PayMongo is not configured.');
        }

        try {
            $response = $call();
        } catch (ConnectionException) {
            throw new PaymongoException('PayMongo could not be reached.');
        }

        if ($response->successful() || ($allowClientError && $response->clientError() && $response->status() !== 401 && $response->status() !== 429)) {
            return $response;
        }

        $codes = collect((array) $response->json('errors', []))
            ->map(fn (mixed $error): string => is_array($error) ? (string) ($error['code'] ?? 'error') : 'error')
            ->implode(', ');

        throw new PaymongoException("PayMongo answered {$response->status()}".($codes === '' ? '.' : " ({$codes})."), $response->status());
    }

    /**
     * @return array<string, mixed>
     *
     * @throws PaymongoException
     */
    private function data(Response $response): array
    {
        $data = $response->json('data');

        if (! is_array($data) || ! isset($data['id'])) {
            throw new PaymongoException('PayMongo answered without the object.');
        }

        return $data;
    }
}
