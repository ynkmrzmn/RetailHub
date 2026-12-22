<?php

namespace Database\Factories;

use App\Models\Branch;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Branch>
 */
class BranchFactory extends Factory
{
    public function definition(): array
    {
        $city = fake()->randomElement(['Kuala Lumpur', 'Shah Alam', 'Ipoh', 'Johor Bahru', 'Penang', 'Seremban']);

        return [
            'code' => strtoupper(fake()->unique()->lexify('???')),
            'name' => $city.' '.fake()->randomElement(['Central', 'Mall', 'Square', 'Plaza']),
            'city' => $city,
        ];
    }
}
