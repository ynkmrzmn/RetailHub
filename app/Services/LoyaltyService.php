<?php

namespace App\Services;

use App\Enums\MemberTier;

/**
 * Loyalty-point rules, kept in one place so they are easy to test and change.
 *
 *  - Earning: 1 point per whole RM 1 paid, multiplied by the member's tier
 *    (Silver x1, Gold x1.5, Platinum x2).
 *  - Redeeming: 100 points = RM 1 off, so 1 point is worth 1 sen.
 */
class LoyaltyService
{
    public const SEN_PER_POINT = 1;

    public function pointsEarned(int $amountPaidSen, MemberTier $tier): int
    {
        $wholeRinggit = intdiv(max($amountPaidSen, 0), 100);

        return (int) floor($wholeRinggit * $tier->multiplier());
    }

    public function redemptionValueSen(int $points): int
    {
        return $points * self::SEN_PER_POINT;
    }

    /** The most points a member can use on a bill of this size. */
    public function maxRedeemable(int $pointsBalance, int $subtotalSen): int
    {
        return min($pointsBalance, intdiv($subtotalSen, self::SEN_PER_POINT));
    }
}
