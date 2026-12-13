<?php

namespace App\Services\Rewards;

use App\Enums\RedemptionStatus;
use App\Enums\RewardKind;
use App\Models\Client;
use App\Models\RewardRedemption;
use App\Models\User;
use App\Services\ClientService;
use App\Services\Notification\RewardNotificationService;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Redeeming Regray Rewards points: the client asks, staff decide.
 *
 * A request holds its points straight away, so they cannot be asked for
 * twice; approving spends them, declining gives them back. Each step locks
 * the member's record, so two requests at once cannot overspend.
 */
class RedemptionService
{
    public function __construct(
        public readonly RewardsService $rewards,
        public readonly ClientService $clients,
        public readonly RewardNotificationService $notifications,
    ) {}

    /** @throws ValidationException When the points are too few or more than the client has. */
    public function request(User $client, RewardKind $reward, int $points, ?string $note): RewardRedemption
    {
        $member = $this->clients->findOrCreateForUser($client);

        $redemption = DB::transaction(function () use ($client, $member, $reward, $points, $note): RewardRedemption {
            $member = $this->lock($member);
            $available = $this->rewards->account($member, $client)['available'];

            if ($points < RewardsService::MINIMUM_REDEMPTION) {
                throw ValidationException::withMessages([
                    'points' => 'Redeem at least '.number_format(RewardsService::MINIMUM_REDEMPTION).' points.',
                ]);
            }

            if ($points > $available) {
                throw ValidationException::withMessages([
                    'points' => 'You have '.number_format($available).' points to redeem.',
                ]);
            }

            return RewardRedemption::query()->create([
                'client_id' => $member->id,
                'requested_by' => $client->id,
                'reward' => $reward,
                'points' => $points,
                'note' => $note,
            ]);
        });

        $this->notifications->requested($redemption);

        return $redemption;
    }

    /** @throws ValidationException When it is already decided, or the client no longer has the points. */
    public function approve(RewardRedemption $redemption, User $staff): RewardRedemption
    {
        $redemption = DB::transaction(function () use ($redemption, $staff): RewardRedemption {
            $member = $this->lock($redemption->client()->firstOrFail());
            $redemption = $this->pending($redemption);
            $account = $this->rewards->account($member);

            // Its own points are held already, so they are added back before checking.
            if ($redemption->points > $account['earned'] - $account['redeemed'] - $account['held'] + $redemption->points) {
                throw ValidationException::withMessages([
                    'redemption' => 'The client no longer has enough points for this request.',
                ]);
            }

            $redemption->forceFill([
                'status' => RedemptionStatus::Approved,
                'decided_by' => $staff->id,
                'decided_at' => Date::now(),
            ])->save();

            return $redemption;
        });

        $this->notifications->decided($redemption);

        return $redemption;
    }

    /** @throws ValidationException When it is already decided. */
    public function decline(RewardRedemption $redemption, User $staff, string $reason): RewardRedemption
    {
        $redemption = DB::transaction(function () use ($redemption, $staff, $reason): RewardRedemption {
            $this->lock($redemption->client()->firstOrFail());
            $redemption = $this->pending($redemption);

            $redemption->forceFill([
                'status' => RedemptionStatus::Declined,
                'decline_reason' => $reason,
                'decided_by' => $staff->id,
                'decided_at' => Date::now(),
            ])->save();

            return $redemption;
        });

        $this->notifications->decided($redemption);

        return $redemption;
    }

    private function lock(Client $member): Client
    {
        return Client::query()->lockForUpdate()->findOrFail($member->id);
    }

    /** The request as it is now, refused unless it still waits. */
    private function pending(RewardRedemption $redemption): RewardRedemption
    {
        $fresh = RewardRedemption::query()->lockForUpdate()->findOrFail($redemption->id);

        if (! $fresh->isPending()) {
            throw ValidationException::withMessages([
                'redemption' => 'This request has already been '.strtolower($fresh->status->label()).'.',
            ]);
        }

        return $fresh;
    }
}
