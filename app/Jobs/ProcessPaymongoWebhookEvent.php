<?php

namespace App\Jobs;

use App\Models\OnlinePayment;
use App\Models\PaymongoWebhookEvent;
use App\Services\Payments\OnlinePaymentService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Date;
use Throwable;

/**
 * Acts on a stored PayMongo webhook event. The event only says which
 * checkout to look at: a checkout session's own id, or for a payment event
 * its payment intent. OnlinePaymentService::sync() then asks PayMongo for
 * that checkout and records what PayMongo says, so a forged or stale event
 * can change nothing. An event about a checkout Regray did not make is
 * marked processed and left.
 *
 * Retried with backoff while PayMongo cannot be reached; after the last try
 * the event is marked failed, and the sweep (payments:sync) still settles
 * the payment.
 */
class ProcessPaymongoWebhookEvent implements ShouldQueue
{
    use Queueable;

    public int $tries = 5;

    /** @var list<int> */
    public array $backoff = [10, 30, 120, 600];

    public function __construct(
        public readonly int $eventId,
    ) {}

    public function handle(OnlinePaymentService $payments): void
    {
        $event = PaymongoWebhookEvent::query()->find($this->eventId);

        if ($event === null || $event->processed_at !== null) {
            return;
        }

        $object = (array) data_get($event->decodedPayload(), 'data.attributes.data', []);
        $payment = match ($event->type) {
            'checkout_session.payment.paid' => $this->find('checkout_session_id', data_get($object, 'id')),
            default => $this->find('payment_intent_id', data_get($object, 'attributes.payment_intent_id')),
        };

        if ($payment !== null) {
            $payments->sync($payment);
        }

        $event->forceFill(['processed_at' => Date::now(), 'failed_at' => null, 'error' => null])->save();
    }

    public function failed(?Throwable $exception): void
    {
        PaymongoWebhookEvent::query()->whereKey($this->eventId)->update([
            'failed_at' => Date::now()->setTimezone(config('app.timezone')),
            'error' => $exception === null ? null : substr($exception->getMessage(), 0, 1000),
        ]);
    }

    private function find(string $column, mixed $id): ?OnlinePayment
    {
        return is_string($id) && $id !== '' ? OnlinePayment::query()->where($column, $id)->first() : null;
    }
}
