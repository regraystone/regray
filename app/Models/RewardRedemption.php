<?php

namespace App\Models;

use App\Enums\RedemptionStatus;
use App\Enums\RewardKind;
use Database\Factories\RewardRedemptionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * A client's request to redeem Regray Rewards points. Pending holds its
 * points; staff approve it (spent) or decline it (given back).
 *
 * @property int $id
 * @property int $client_id The member: a client record, with or without an account.
 * @property int|null $requested_by
 * @property RewardKind $reward
 * @property int $points
 * @property string|null $note
 * @property RedemptionStatus $status
 * @property string|null $decline_reason
 * @property int|null $decided_by
 * @property Carbon|null $decided_at
 * @property Carbon $created_at
 * @property Carbon $updated_at
 */
#[Fillable(['client_id', 'requested_by', 'reward', 'points', 'note', 'status', 'decline_reason', 'decided_by', 'decided_at'])]
class RewardRedemption extends Model
{
    /** @use HasFactory<RewardRedemptionFactory> */
    use HasFactory;

    protected $attributes = [
        'status' => 'pending',
    ];

    protected function casts(): array
    {
        return [
            'reward' => RewardKind::class,
            'status' => RedemptionStatus::class,
            'points' => 'integer',
            'decided_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<Client, $this> */
    public function client(): BelongsTo
    {
        return $this->belongsTo(Client::class);
    }

    /** @return BelongsTo<User, $this> */
    public function requestedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'requested_by');
    }

    /** @return BelongsTo<User, $this> */
    public function decidedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'decided_by');
    }

    public function isPending(): bool
    {
        return $this->status === RedemptionStatus::Pending;
    }
}
