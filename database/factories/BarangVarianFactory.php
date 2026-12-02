<?php

namespace Database\Factories;

use App\Models\Barang;
use App\Models\BarangVarian;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BarangVarian>
 */
class BarangVarianFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'barang_id' => Barang::factory(),
            'kode_varian' => strtoupper(fake()->unique()->bothify('??####')),
            'nama_varian' => fake()->words(3, true),
            'tipe_excel' => null,
            'price_list' => 1_000_000,
            'harga_pokok' => 100_000,
            'aktif' => true,
        ];
    }
}
