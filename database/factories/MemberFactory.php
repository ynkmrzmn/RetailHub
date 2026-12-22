<?php

namespace Database\Factories;

use App\Enums\MemberTier;
use App\Models\Member;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Member>
 */
class MemberFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'phone' => '01'.fake()->unique()->numerify('########'),
            'email' => fake()->boolean(70) ? fake()->unique()->safeEmail() : null,
            'tier' => MemberTier::Silver,
            'points_balance' => 0,
            'total_spent_sen' => 0,
        ];
    }

    public function withPoints(int $points): static
    {
        return $this->state(fn () => ['points_balance' => $points]);
    }

    public function gold(): static
    {
        return $this->state(fn () => [
            'tier' => MemberTier::Gold,
            'total_spent_sen' => MemberTier::Gold->threshold(),
        ]);
    }
}
