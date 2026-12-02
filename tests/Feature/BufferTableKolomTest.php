<?php

namespace Tests\Feature;

use App\Filament\Resources\BufferStocks\Pages\ListBufferStocks;
use App\Models\Barang;
use App\Models\BarangVarian;
use App\Models\Gudang;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Tabel Gudang Buffer Stock satu baris per barang, tanpa kontrol grouping.
 * Varian per ukuran tampil dalam detail expand.
 */
class BufferTableKolomTest extends TestCase
{
    use RefreshDatabase;

    public function test_tabel_punya_kolom_kode_nama_dan_tanpa_grouping(): void
    {
        Gudang::factory()->buffer()->create();
        $barang = Barang::factory()->create([
            'nama' => 'Dorsal Lumbar Back Support',
            'keterangan' => 'MWATL01',
        ]);
        BarangVarian::create([
            'barang_id' => $barang->id,
            'kode_varian' => 'MWATL01',
            'nama_varian' => 'Dorsal Lumbar Back Support',
            'tipe_excel' => 'Univ',
            'size' => 'S',
            'aktif' => true,
        ]);

        $html = Livewire::actingAs(User::factory()->supervisor()->create())
            ->test(ListBufferStocks::class)
            ->html();

        $this->assertStringNotContainsString('Kelompokkan berdasar', $html);
        $this->assertStringNotContainsString('Naik', $html);
        $this->assertStringContainsString('Kode — Nama Barang', $html);
        $this->assertStringContainsString('MWATL01', $html);
        $this->assertStringContainsString('Stock RT / LT / Univ', $html);
        $this->assertStringContainsString('fi-expand-btn', $html);
    }

    public function test_kolom_size_tidak_menampilkan_nama_varian(): void
    {
        Gudang::factory()->buffer()->create();
        $barang = Barang::factory()->create([
            'nama' => 'Dorsal Lumbar Back Support',
            'keterangan' => 'MWATL01',
        ]);
        BarangVarian::create([
            'barang_id' => $barang->id,
            'kode_varian' => 'MWATL01',
            'nama_varian' => 'Dorsal Lumbar Back Support',
            'tipe_excel' => 'Univ',
            'size' => null,
            'aktif' => true,
        ]);

        $html = Livewire::actingAs(User::factory()->supervisor()->create())
            ->test(ListBufferStocks::class)
            ->html();

        // Varian tidak ditampilkan di baris induk; label nama barang hanya sekali.
        $this->assertSame(1, substr_count($html, 'Dorsal Lumbar Back Support'));
    }
}
