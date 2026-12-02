<?php

namespace Database\Factories;

use App\Enums\GudangTipe;
use App\Models\Gudang;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Gudang>
 */
class GudangFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'nama' => 'Gudang '.fake()->unique()->city(),
            'pic' => fake()->name(),
            'cabang' => fake()->city(),
            'tipe' => GudangTipe::SiapEdar,
            'aktif' => true,
        ];
    }

    /**
     * Gudang buffer — tempat barang transit sebelum disebar ke cabang.
     */
    public function buffer(): static
    {
        return $this->state(fn (): array => [
            'tipe' => GudangTipe::Buffer,
            'nama' => 'Gudang Buffer '.fake()->unique()->city(),
        ]);
    }
}
