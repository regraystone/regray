<?php

namespace App\Enums;

/**
 * What a client may redeem their points for. Mirrors REWARD_KINDS in
 * lib/rewards.ts and chk_reward_redemptions_reward.
 */
enum RewardKind: string
{
    case ProductCredit = 'product_credit';
    case ProductDiscount = 'product_discount';
    case DeliveryCredit = 'delivery_credit';
    case InstallationCredit = 'installation_credit';
    case FurnitureAccessories = 'furniture_accessories';

    public function label(): string
    {
        return match ($this) {
            self::ProductCredit => 'Product credit',
            self::ProductDiscount => 'Product discount',
            self::DeliveryCredit => 'Delivery credit',
            self::InstallationCredit => 'Installation credit',
            self::FurnitureAccessories => 'Furniture and home accessories',
        };
    }
}
