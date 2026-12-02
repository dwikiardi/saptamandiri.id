<?php

namespace Database\Factories;

use App\Models\Barang;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Barang>
 */
class BarangFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nama' => 'Produk '.fake()->unique()->word(),
            'keterangan' => fake()->sentence(3),
            'brand' => fake()->randomElement(['E-Life', 'KEBO']),
            'no_reg_akl' => fake()->numerify('###########'),
            'masa_berlaku' => fake()->dateTimeBetween('now', '+5 years'),
            'hs_code' => '90219000',
            'aktif' => true,
        ];
    }
}
