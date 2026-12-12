<?php

namespace App\Services\Rewards;

use App\Enums\PaymentStatus;
use App\Enums\RedemptionStatus;
use App\Enums\RewardTier;
use App\Enums\SalesStatus;
use App\Models\Client;
use App\Models\Inquiry;
use App\Models\RewardRedemption;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Carbon;

/**
 * Regray Rewards, read off what a client has bought: a member's tier, points
 * and history.
 *
 * - Points are earned when an inquiry is fully paid: its contract total, at
 *   one base point per ₱25 times the rate of the tier the client held before
 *   it (RewardTier::pointsFor()). Earned points are never stored, so an
 *   inquiry sent for refund or refunded stops counting at once.
 * - Pending points are the same for an approved inquiry still being paid, at
 *   the tier it would be credited at.
 * - The tier follows lifetime purchases (the fully paid contract totals) and
 *   never drops for redeeming.
 * - Available points are what is earned less what is redeemed (approved) and
 *   held (requested, waiting for staff).
 *
 * The member is a client record, so a walk-in earns too; an account's
 * inquiries count whether or not they name its record.
 */
class RewardsService
{
    /** What one point is worth, in centavos (₱0.25). */
    public const POINT_CENTAVOS = 25;

    /** The fewest points one request may redeem. */
    public const MINIMUM_REDEMPTION = 1000;

    /** The client record an account earns under; null until it has one. */
    public function memberFor(User $user): ?Client
    {
        return Client::query()->where('user_id', $user->id)->first();
    }

    /**
     * Everything the Rewards page shows for a member.
     *
     * @return array{
     *     tier: RewardTier,
     *     lifetimeCentavos: int,
     *     earned: int,
     *     pending: int,
     *     held: int,
     *     redeemed: int,
     *     available: int,
     *     earnings: list<array{inquiry: Inquiry, points: int, tier: RewardTier, at: Carbon}>,
     *     upcoming: list<array{inquiry: Inquiry, points: int, tier: RewardTier}>,
     *     redemptions: Collection<int, RewardRedemption>,
     * }
     */
    public function account(?Client $member, ?User $account = null): array
    {
        $userId = $account->id ?? $member?->user_id;
        $lifetime = 0;
        $earnings = [];
        $upcoming = [];

        foreach ($this->paidInquiries($member, $userId) as $inquiry) {
            $tier = RewardTier::forLifetime($lifetime / 100);
            $earnings[] = [
                'inquiry' => $inquiry,
                'points' => $tier->pointsFor((string) $inquiry->contract_total),
                'tier' => $tier,
                'at' => $inquiry->payment_status_changed_at ?? $inquiry->updated_at,
            ];
            $lifetime += RewardTier::centavos((string) $inquiry->contract_total);
        }

        $tier = RewardTier::forLifetime($lifetime / 100);
        $projected = $lifetime;

        foreach ($this->unpaidInquiries($member, $userId) as $inquiry) {
            $creditedAt = RewardTier::forLifetime($projected / 100);
            $upcoming[] = [
                'inquiry' => $inquiry,
                'points' => $creditedAt->pointsFor((string) $inquiry->contract_total),
                'tier' => $creditedAt,
            ];
            $projected += RewardTier::centavos((string) $inquiry->contract_total);
        }

        $redemptions = $member === null
            ? new Collection
            : RewardRedemption::query()->where('client_id', $member->id)->latest('id')->get();

        $earned = array_sum(array_column($earnings, 'points'));
        $held = (int) $redemptions->where('status', RedemptionStatus::Pending)->sum('points');
        $redeemed = (int) $redemptions->where('status', RedemptionStatus::Approved)->sum('points');

        return [
            'tier' => $tier,
            'lifetimeCentavos' => $lifetime,
            'earned' => $earned,
            'pending' => array_sum(array_column($upcoming, 'points')),
            'held' => $held,
            'redeemed' => $redeemed,
            'available' => max(0, $earned - $redeemed - $held),
            'earnings' => $earnings,
            'upcoming' => $upcoming,
            'redemptions' => $redemptions,
        ];
    }

    /** What `$points` are worth, in centavos. */
    public static function valueCentavos(int $points): int
    {
        return $points * self::POINT_CENTAVOS;
    }

    /**
     * The member's fully paid inquiries, in the order they were paid.
     *
     * @return Collection<int, Inquiry>
     */
    private function paidInquiries(?Client $member, ?int $userId): Collection
    {
        return $this->inquiriesOf($member, $userId)
            ->where('payment_status', PaymentStatus::FullyPaid->value)
            ->orderBy('payment_status_changed_at')
            ->orderBy('id')
            ->get();
    }

    /**
     * The member's approved inquiries still being paid, oldest first.
     *
     * @return Collection<int, Inquiry>
     */
    private function unpaidInquiries(?Client $member, ?int $userId): Collection
    {
        return $this->inquiriesOf($member, $userId)
            ->whereIn('payment_status', [PaymentStatus::Awaiting->value, PaymentStatus::Partial->value])
            ->orderBy('id')
            ->get();
    }

    /**
     * The member's won inquiries with a contract total: on their record, or
     * sent from their account. Nothing when there is neither.
     *
     * @return Builder<Inquiry>
     */
    private function inquiriesOf(?Client $member, ?int $userId): Builder
    {
        return Inquiry::query()
            ->where('sales_status', SalesStatus::Won->value)
            ->whereNotNull('contract_total')
            ->where(function (Builder $query) use ($member, $userId) {
                $query->whereRaw('1 = 0')
                    ->when($member !== null, fn (Builder $query) => $query->orWhere('client_record_id', $member?->id))
                    ->when($userId !== null, fn (Builder $query) => $query->orWhere('client_id', $userId));
            });
    }
}
