<?php

namespace Tests\Feature;

use App\Filament\Resources\BufferStocks\Pages\ListBufferStocks;
use App\Models\Barang;
use App\Models\BarangVarian;
use App\Models\BufferStock;
use App\Models\Gudang;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Semua varian aktif harus muncul di Gudang Buffer Stock WALAU stoknya nol —
 * termasuk varian yang baru dibuat di Data Referensi dan belum pernah menerima
 * barang masuk. Barang kosong justru yang paling perlu terlihat.
 */
class BufferStockSemuaVarianTest extends TestCase
{
    use RefreshDatabase;

    public function test_varian_tanpa_stok_tetap_muncul_dengan_qty_nol(): void
    {
        $gudang = Gudang::factory()->buffer()->create();

        $varian = BarangVarian::create([
            'barang_id' => Barang::factory()->create(['nama' => 'AFO Leaf Spring', 'keterangan' => 'MAF0002'])->id,
            'kode_varian' => 'MAF0002',
            'nama_varian' => 'AFO Leaf Spring',
            'tipe_excel' => 'RT',
            'size' => 'S',
            'aktif' => true,
        ]);

        $html = Livewire::actingAs(User::factory()->supervisor()->create())
            ->test(ListBufferStocks::class)
            ->html();

        $this->assertStringContainsString('MAF0002', $html, 'Varian aktif yang belum pernah menerima stok harus tetap tampil di daftar.');

        // Setelah barang masuk, baris yang sama yang naik — bukan baris kedua.
        $this->actingAs(User::factory()->supervisor()->create());
        PengambilanBufferFake::tambah($gudang->id, $varian->id, 25);

        $stok = BufferStock::query()
            ->where('gudang_id', $gudang->id)
            ->where('barang_varian_id', $varian->id)
            ->first();

        $this->assertNotNull($stok, 'Baris stok yang muncul di daftar harus jadi baris yang sama yang diisi barang masuk.');
        $this->assertSame(25, $stok->qty);
    }
}

/**
 * Pembungkus kecil supaya test ini tidak memikul seluruh dependensi action
 * Filament — cukup jalur stok yang satu-satunya sah.
 */
class PengambilanBufferFake
{
    public static function tambah(int $gudangId, int $varianId, int $qty): void
    {
        \App\Support\PengambilanBuffer::tambahStok($gudangId, $varianId, $qty, []);
    }
}
