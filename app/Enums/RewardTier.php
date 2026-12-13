<?php

namespace App\Enums;

/**
 * A Regray Rewards membership: set by the client's lifetime purchases, and
 * never lowered by redeeming points. Mirrors REWARD_TIERS in lib/rewards.ts.
 *
 * Each tier earns at its own rate: Silver's is the base point (every ₱25 is
 * one point, worth ₱0.25, so 1%), and the others multiply it.
 */
enum RewardTier: string
{
    case Silver = 'silver';
    case Gold = 'gold';
    case Platinum = 'platinum';
    case Black = 'black';

    /** The tier a client with these lifetime purchases (in pesos) holds. */
    public static function forLifetime(string|float|int $pesos): self
    {
        $centavos = self::centavos($pesos);

        foreach (array_reverse(self::cases()) as $tier) {
            if ($centavos >= $tier->minimumCentavos()) {
                return $tier;
            }
        }

        return self::Silver;
    }

    public function label(): string
    {
        return ucfirst($this->value);
    }

    /** The lifetime purchases, in centavos, that reach this tier. */
    public function minimumCentavos(): int
    {
        return match ($this) {
            self::Silver => 0,
            self::Gold => 1_000_000_00,
            self::Platinum => 5_000_000_00,
            self::Black => 10_000_000_00,
        };
    }

    /** What this tier earns back, in basis points of what is spent (150 is 1.5%). */
    public function rateBasisPoints(): int
    {
        return match ($this) {
            self::Silver => 100,
            self::Gold => 150,
            self::Platinum => 200,
            self::Black => 300,
        };
    }

    /** The tier after this one; null for Black. */
    public function next(): ?self
    {
        return match ($this) {
            self::Silver => self::Gold,
            self::Gold => self::Platinum,
            self::Platinum => self::Black,
            self::Black => null,
        };
    }

    /**
     * The points a purchase of `$pesos` earns at this tier: one base point
     * per ₱25, times the tier's multiple, rounded down.
     */
    public function pointsFor(string|float|int $pesos): int
    {
        return intdiv(self::centavos($pesos) * $this->rateBasisPoints(), 2500 * 100);
    }

    public static function centavos(string|float|int $pesos): int
    {
        return (int) round(((float) $pesos) * 100);
    }
}
