<?php

namespace App\Http\Resources\Rewards;

use App\Enums\RedemptionStatus;
use App\Enums\RewardTier;
use App\Models\Inquiry;
use App\Models\RewardRedemption;
use App\Services\Rewards\RewardsService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Carbon;

/**
 * A member's Regray Rewards, as the Rewards page reads them
 * (RewardsService::account()). Money is in centavos, for the page to format.
 *
 * `history` is newest first: points earned on a fully paid inquiry (plus),
 * and requests to redeem (minus; a declined one gave its points back).
 *
 * @property-read array{
 *     tier: RewardTier,
 *     lifetimeCentavos: int,
 *     earned: int,
 *     pending: int,
 *     held: int,
 *     redeemed: int,
 *     available: int,
 *     earnings: list<array{inquiry: Inquiry, points: int, tier: RewardTier, at: Carbon}>,
 *     upcoming: list<array{inquiry: Inquiry, points: int, tier: RewardTier}>,
 *     redemptions: iterable<RewardRedemption>,
 * } $resource
 */
class RewardsAccountResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $account = $this->resource;
        $tier = $account['tier'];
        $next = $tier->next();

        $history = [
            ...array_map(fn (array $earning): array => [
                'id' => 'earned-'.$earning['inquiry']->id,
                'kind' => 'earned',
                'title' => $earning['inquiry']->name,
                'detail' => $earning['inquiry']->reference.' · fully paid · '.$earning['tier']->label().' rate',
                'points' => $earning['points'],
                'status' => null,
                'at' => $earning['at']->toIso8601String(),
            ], $account['earnings']),
            ...collect($account['redemptions'])->map(fn (RewardRedemption $redemption): array => [
                'id' => 'redeemed-'.$redemption->id,
                'kind' => 'redeemed',
                'title' => $redemption->reward->label(),
                'detail' => match ($redemption->status) {
                    RedemptionStatus::Pending => 'Waiting for approval',
                    RedemptionStatus::Approved => 'Approved',
                    RedemptionStatus::Declined => 'Declined'.($redemption->decline_reason ? ': '.$redemption->decline_reason : ''),
                },
                'points' => $redemption->points,
                'status' => $redemption->status->value,
                'at' => $redemption->created_at->toIso8601String(),
            ])->all(),
        ];

        usort($history, fn (array $a, array $b): int => strcmp($b['at'], $a['at']));

        return [
            'tier' => $tier->value,
            'lifetimeCentavos' => $account['lifetimeCentavos'],
            'nextTier' => $next === null ? null : [
                'tier' => $next->value,
                'minimumCentavos' => $next->minimumCentavos(),
            ],
            'available' => $account['available'],
            'availableValueCentavos' => RewardsService::valueCentavos($account['available']),
            'pending' => $account['pending'],
            'held' => $account['held'],
            'redeemed' => $account['redeemed'],
            'earned' => $account['earned'],
            'upcoming' => array_map(fn (array $item): array => [
                'reference' => $item['inquiry']->reference,
                'name' => $item['inquiry']->name,
                'points' => $item['points'],
            ], $account['upcoming']),
            'history' => $history,
        ];
    }
}
