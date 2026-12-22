<?php

namespace Tests\Unit;

use App\Enums\MemberTier;
use App\Services\LoyaltyService;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class LoyaltyServiceTest extends TestCase
{
    public static function earningCases(): array
    {
        return [
            'silver, whole ringgit only' => [6530, MemberTier::Silver, 65],
            'gold rounds down'           => [6530, MemberTier::Gold, 97],
            'platinum doubles'           => [6530, MemberTier::Platinum, 130],
            'under RM 1 earns nothing'   => [99, MemberTier::Platinum, 0],
            'zero bill'                  => [0, MemberTier::Silver, 0],
        ];
    }

    #[DataProvider('earningCases')]
    public function test_points_earned(int $paidSen, MemberTier $tier, int $expected): void
    {
        $this->assertSame($expected, (new LoyaltyService)->pointsEarned($paidSen, $tier));
    }

    public function test_one_hundred_points_are_worth_one_ringgit(): void
    {
        $this->assertSame(100, (new LoyaltyService)->redemptionValueSen(100));
    }

    public function test_redemption_is_capped_by_the_bill(): void
    {
        $loyalty = new LoyaltyService;

        $this->assertSame(450, $loyalty->maxRedeemable(1000, 450));  // bill is RM 4.50
        $this->assertSame(300, $loyalty->maxRedeemable(300, 5000));  // member only has 300 points
    }

    public function test_tier_follows_lifetime_spend(): void
    {
        $this->assertSame(MemberTier::Silver, MemberTier::forLifetimeSpend(99_999));
        $this->assertSame(MemberTier::Gold, MemberTier::forLifetimeSpend(100_000));
        $this->assertSame(MemberTier::Platinum, MemberTier::forLifetimeSpend(500_000));
    }
}
