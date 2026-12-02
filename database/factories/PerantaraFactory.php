<?php

namespace Database\Factories;

use App\Models\Perantara;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Perantara>
 */
class PerantaraFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nama' => fake()->unique()->name(),
            'area' => 'Bali',
            'aktif' => true,
        ];
    }
}
