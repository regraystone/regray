<?php

namespace App\Http\Controllers\Webhook;

use App\Http\Controllers\Controller;
use App\Jobs\ProcessPaymongoWebhookEvent;
use App\Models\PaymongoWebhookEvent;
use App\Services\Payments\PaymongoClient;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;

/**
 * PayMongo's webhook, signed (VerifyPaymongoSignature). Stores the events
 * Regray acts on and leaves the work to the queue
 * (ProcessPaymongoWebhookEvent), so it answers within PayMongo's ten seconds.
 *
 * Always 200 once signed, so PayMongo stops retrying: an event of another
 * type, of the other mode (test events with live keys, or the reverse) or a
 * repeat of one already stored is dropped.
 */
class PaymongoWebhookController extends Controller
{
    /** The events that can mean a payment has gone through or failed. */
    public const EVENTS = ['checkout_session.payment.paid', 'payment.paid', 'payment.failed'];

    public function __construct(
        public readonly PaymongoClient $paymongo,
    ) {}

    public function receive(Request $request): JsonResponse
    {
        $payload = json_decode($request->getContent(), true);
        $eventId = data_get($payload, 'data.id');
        $type = data_get($payload, 'data.attributes.type');
        $livemode = (bool) data_get($payload, 'data.attributes.livemode');

        if (is_string($eventId) && strlen($eventId) <= 64 && in_array($type, self::EVENTS, true) && $livemode === $this->paymongo->isLive()) {
            $stored = PaymongoWebhookEvent::query()->insertOrIgnore([
                'event_id' => $eventId,
                'type' => $type,
                'livemode' => $livemode,
                'payload' => $request->getContent(),
                'received_at' => Date::now()->setTimezone(config('app.timezone')),
            ]);

            if ($stored > 0) {
                ProcessPaymongoWebhookEvent::dispatch((int) PaymongoWebhookEvent::query()->where('event_id', $eventId)->value('id'));
            }
        }

        return response()->json(['received' => true]);
    }
}
