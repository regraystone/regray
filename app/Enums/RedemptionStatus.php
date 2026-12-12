<?php

namespace App\Enums;

/**
 * Where a request to redeem points stands. Pending holds its points until
 * staff approve it (spent) or decline it (given back). Mirrors
 * chk_reward_redemptions_status.
 */
enum RedemptionStatus: string
{
    case Pending = 'pending';
    case Approved = 'approved';
    case Declined = 'declined';

    public function label(): string
    {
        return ucfirst($this->value);
    }
}
