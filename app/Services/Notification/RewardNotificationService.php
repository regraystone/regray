<?php

namespace App\Services\Notification;

use App\Enums\NotificationType;
use App\Enums\Permission;
use App\Enums\RedemptionStatus;
use App\Models\RewardRedemption;
use App\Models\User;

/**
 * Regray Rewards notifications, about a request to redeem points.
 *
 * - Requested: the staff who decide requests (`redemptions.update`) are told
 *   who asked and for what; the client is not, as the page already says.
 * - Approved or declined: the client is told, with the reason when declined.
 *
 * A walk-in, with no account, is never told.
 */
class RewardNotificationService
{
    public function __construct(
        public readonly NotificationService $notifications,
    ) {}

    public function requested(RewardRedemption $redemption): void
    {
        $name = $redemption->client->full_name;
        $points = number_format($redemption->points);
        $deciders = User::permission(Permission::RedemptionsUpdate->value)->get()
            ->reject(fn (User $user): bool => $user->id === $redemption->requested_by);

        $this->notifications->send(
            $deciders,
            NotificationType::Reward,
            $redemption->id,
            "{$name} asked to redeem {$points} points for {$this->reward($redemption)}.",
        );
    }

    public function decided(RewardRedemption $redemption): void
    {
        $account = $redemption->client->user;

        if ($account === null) {
            return;
        }

        $points = number_format($redemption->points);
        $body = $redemption->status === RedemptionStatus::Approved
            ? "Your request to redeem {$points} points for {$this->reward($redemption)} was approved."
            : "Your request to redeem {$points} points for {$this->reward($redemption)} was declined: {$redemption->decline_reason}";

        $this->notifications->send([$account], NotificationType::Reward, $redemption->id, mb_strimwidth($body, 0, 255, '…'));
    }

    /** The reward in a sentence: "a delivery credit", "an installation credit". */
    private function reward(RewardRedemption $redemption): string
    {
        $label = mb_strtolower($redemption->reward->label());

        return match (true) {
            str_starts_with($label, 'furniture') => $label,
            in_array($label[0], ['a', 'e', 'i', 'o', 'u'], true) => "an {$label}",
            default => "a {$label}",
        };
    }
}
