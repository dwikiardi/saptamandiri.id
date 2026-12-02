<?php

namespace Database\Factories;

use App\Models\Barang;
use App\Models\BarangVarian;
use App\Models\BufferStock;
use App\Models\Gudang;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BufferStock>
 */
class BufferStockFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'gudang_id' => Gudang::factory()->buffer(),
            'barang_id' => Barang::factory(),
            // Varian harus berasal dari barang yang SAMA. Tanpa ini, factory
            // menghasilkan kombinasi barang/varian yang tidak mungkin ada dan
            // tes lolos padahal datanya mustahil.
            'barang_varian_id' => fn (array $atribut): int => BarangVarian::factory()
                ->create(['barang_id' => $atribut['barang_id']])
                ->id,
            'qty' => 0,
        ];
    }

    /**
     * Stok yang sudah terisi — untuk tes pengambilan.
     */
    public function denganQty(int $qty): static
    {
        return $this->state(fn (): array => ['qty' => $qty]);
    }
}
