<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Support\Carbon;

/**
 * A PayMongo webhook delivery as it arrived, waiting for or done with
 * ProcessPaymongoWebhookEvent. Nothing in it is trusted: processing only
 * takes the checkout it names and asks PayMongo for that checkout itself.
 *
 * @property int $id
 * @property string $event_id
 * @property string $type
 * @property bool $livemode
 * @property string $payload The raw body.
 * @property Carbon $received_at
 * @property Carbon|null $processed_at
 * @property Carbon|null $failed_at
 * @property string|null $error
 */
#[Fillable(['event_id', 'type', 'livemode', 'payload', 'received_at', 'processed_at', 'failed_at', 'error'])]
class PaymongoWebhookEvent extends Model
{
    use MassPrunable;

    public const RETENTION_DAYS = 30;

    public $timestamps = false;

    protected function casts(): array
    {
        return [
            'livemode' => 'boolean',
            'received_at' => 'datetime',
            'processed_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    /** @return array<string, mixed> */
    public function decodedPayload(): array
    {
        $decoded = json_decode($this->payload, true);

        return is_array($decoded) ? $decoded : [];
    }

    /** @return Builder<static> */
    public function prunable(): Builder
    {
        return static::query()->where('received_at', '<', now()->subDays(self::RETENTION_DAYS));
    }
}
