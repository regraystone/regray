<?php

namespace App\Http\Resources\Rewards;

use App\Models\RewardRedemption;
use App\Services\ClientService;
use App\Services\Rewards\RewardsService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * One request to redeem points, as Redemptions lists it.
 *
 * @mixin RewardRedemption
 */
class RedemptionRowResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $client = $this->client;

        return [
            'id' => $this->id,
            'clientId' => $client->id,
            'client' => $client->full_name,
            'contact' => ClientService::email($client, $client->user) ?? ClientService::phone($client, $client->user),
            'reward' => $this->reward->label(),
            'points' => $this->points,
            'valueCentavos' => RewardsService::valueCentavos($this->points),
            'note' => $this->note,
            'status' => $this->status->value,
            'declineReason' => $this->decline_reason,
            'decidedBy' => $this->decidedBy?->name,
            'requestedAt' => $this->created_at->toIso8601String(),
            'decidedAt' => $this->decided_at?->toIso8601String(),
        ];
    }
}
