<?php

namespace Database\Factories;

use App\Enums\TimMarketing;
use App\Models\Marketing;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Marketing>
 */
class MarketingFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nama' => fake()->unique()->name(),
            'tim' => fake()->randomElement(TimMarketing::cases()),
            'area' => fake()->city(),
            'aktif' => true,
        ];
    }
}
