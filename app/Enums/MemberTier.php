<?php

namespace App\Enums;

/**
 * Loyalty tiers. A member moves up automatically as their lifetime spend grows,
 * and higher tiers earn points faster.
 */
enum MemberTier: string
{
    case Silver = 'silver';
    case Gold = 'gold';
    case Platinum = 'platinum';

    /** Lifetime spend (in sen) needed to reach each tier. */
    public function threshold(): int
    {
        return match ($this) {
            self::Silver => 0,
            self::Gold => 100_000,      // RM 1,000
            self::Platinum => 500_000,  // RM 5,000
        };
    }

    /** Points earned per RM 1 spent. */
    public function multiplier(): float
    {
        return match ($this) {
            self::Silver => 1.0,
            self::Gold => 1.5,
            self::Platinum => 2.0,
        };
    }

    public static function forLifetimeSpend(int $spentSen): self
    {
        return match (true) {
            $spentSen >= self::Platinum->threshold() => self::Platinum,
            $spentSen >= self::Gold->threshold() => self::Gold,
            default => self::Silver,
        };
    }
}
