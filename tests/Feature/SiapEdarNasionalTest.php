<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\StatusUnit;
use App\Filament\Resources\Units\Pages\ListUnits;
use App\Filament\Resources\Units\Tables\UnitNasionalTable;
use App\Filament\Pages\StockGudangSiapEdarNasional;
use App\Models\Barang;
use App\Models\BarangVarian;
use App\Models\Gudang;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Tab "Rekap Nasional" Gudang Siap Edar — acuan sheet
 * "Stock Gudang Siap Edar Nasional".
 *
 * Dikunci di sini:
 * 1. Satu baris per barang, angka per jenis = jumlah UNIT (bukan baris stok).
 * 2. Uang dijumlahkan dari snapshot unit, bukan harga master.
 * 3. Staff gudang tidak bisa membaca rekap gudang lain lewat URL.
 * 4. Tab lama (daftar per unit) tetap ada dan tidak berubah.
 */
class SiapEdarNasionalTest extends TestCase
{
    use RefreshDatabase;

    private function siapEdar(string $nama = 'Bali'): Gudang
    {
        return Gudang::factory()->create(['nama' => $nama]);
    }

    private function buatUnit(Gudang $gudang, Barang $barang, BarangVarian $varian, array $atribut = []): Unit
    {
        return Unit::create(array_merge([
            'barang_id' => $barang->id,
            'barang_varian_id' => $varian->id,
            'gudang_id' => $gudang->id,
            'tanggal_masuk' => now(),
            'rt_lt_univ' => $varian->tipe_excel,
            'size' => $varian->size,
            'status' => StatusUnit::Ready,
        ], $atribut));
    }

    public function test_satu_baris_per_barang_dengan_angka_per_jenis(): void
    {
        $bali = $this->siapEdar('Bali');
        $barang = Barang::factory()->create(['nama' => 'Life AFO Leaf Spring', 'brand' => 'Elife', 'keterangan' => 'MAF0002 -']);
        $varian = BarangVarian::create([
            'barang_id' => $barang->id,
            'kode_varian' => 'MAF0002-RT-M',
            'nama_varian' => 'RT M',
            'tipe_excel' => 'RT',
            'size' => 'M',
            'price_list' => 954_000,
            'harga_pokok' => 171_000,
            'profit_smi' => 401_000,
        ]);

        $this->buatUnit($bali, $barang, $varian, ['rt_lt_univ' => 'RT', 'size' => 'M', 'price_list' => 954_000]);
        $this->buatUnit($bali, $barang, $varian, ['rt_lt_univ' => 'RT', 'size' => 'M', 'price_list' => 954_000]);
        $this->buatUnit($bali, $barang, $varian, ['rt_lt_univ' => 'LT', 'size' => 'L', 'price_list' => 954_000]);
        $this->buatUnit($bali, $barang, $varian, ['rt_lt_univ' => 'RT', 'size' => 'M', 'price_list' => 954_000, 'status' => StatusUnit::Terjual]);

        $livewire = Livewire::actingAs(User::factory()->create(['role' => Role::SuperAdmin]))
            ->test(StockGudangSiapEdarNasional::class)
            ->assertOk()
            ->assertSee('Stock RT / LT / Univ (pcs)')
            ->assertSee('2 / 1 / 0')
            ->assertSee('3'); // total stock pcs: terjual tidak ikut dihitung

        $barang2 = UnitNasionalTable::applyRingkasanSelect(Barang::query(), null)->whereKey($barang->getKey())->first();

        $this->assertSame(2, (int) $barang2->sum_rt);
        $this->assertSame(1, (int) $barang2->sum_lt);
        $this->assertSame(0, (int) $barang2->sum_univ);
        $this->assertSame(3, (int) $barang2->sum_qty);
        $this->assertSame(954_000.0 * 3, (float) $barang2->total_pricelist);
        $this->assertSame(572_400.0 * 3, (float) $barang2->total_setor);
        $this->assertSame(401_400.0 * 3, (float) $barang2->total_profit);
    }

    public function test_staf_gudang_hanya_melihat_gudangnya(): void
    {
        $bali = $this->siapEdar('Bali');
        $jakarta = $this->siapEdar('Jakarta');
        $barang = Barang::factory()->create();
        $varian = BarangVarian::create([
            'barang_id' => $barang->id,
            'kode_varian' => 'UJI-RT-M',
            'nama_varian' => 'RT M',
            'tipe_excel' => 'RT',
            'size' => 'M',
        ]);

        $this->buatUnit($bali, $barang, $varian);
        $this->buatUnit($jakarta, $barang, $varian);

        $staf = User::factory()->create(['role' => \App\Enums\Role::Gudang, 'gudang_id' => $bali->id]);

        Livewire::actingAs($staf)
            ->test(StockGudangSiapEdarNasional::class)
            ->assertOk();

        $barang2 = UnitNasionalTable::applyRingkasanSelect(Barang::query(), null)->whereKey($barang->getKey())->first();

        $this->assertSame(1, (int) $barang2->sum_qty);
    }

    public function test_barang_tanpa_stok_siap_edar_tidak_muncul(): void
    {
        $barang = Barang::factory()->create();

        Livewire::actingAs(User::factory()->create(['role' => Role::SuperAdmin]))
            ->test(StockGudangSiapEdarNasional::class)
            ->assertOk()
            ->assertDontSee($barang->nama);
    }

    public function test_rincian_expand_menampilkan_unit_barang_itu(): void
    {
        $bali = $this->siapEdar('Bali');
        $barang = Barang::factory()->create();
        $barangLain = Barang::factory()->create();
        $varian = BarangVarian::create(['barang_id' => $barang->id, 'kode_varian' => 'UJI1', 'nama_varian' => 'RT M', 'tipe_excel' => 'RT', 'size' => 'M']);
        $varianLain = BarangVarian::create(['barang_id' => $barangLain->id, 'kode_varian' => 'UJI2', 'nama_varian' => 'RT M', 'tipe_excel' => 'RT', 'size' => 'M']);

        $this->buatUnit($bali, $barang, $varian);
        $this->buatUnit($bali, $barang, $varian);
        $this->buatUnit($bali, $barangLain, $varianLain);

        $this->actingAs(User::factory()->create(['role' => Role::SuperAdmin]));

        $rincian = UnitNasionalTable::unitSiapEdar()->where('units.barang_id', $barang->id);

        $this->assertSame(2, $rincian->count());
        $this->assertSame(2, $rincian->pluck('kode_gb')->unique()->count());
    }

    public function test_dua_menu_sidebar_dengan_judul_yang_benar(): void
    {
        $this->actingAs(User::factory()->create(['role' => Role::SuperAdmin]));

        $this->assertSame('Stock Gudang Siap Edar PerArea', ListUnits::getNavigationLabel());
        $this->assertSame(
            'Stock Gudang Siap Edar Nasional',
            StockGudangSiapEdarNasional::getNavigationLabel(),
        );

        // Kedua halaman mendaftar di sidebar sebagai menu terpisah; bukan tab
        // di dalam satu halaman.
        $this->assertTrue(ListUnits::shouldRegisterNavigation());
        $this->assertTrue(StockGudangSiapEdarNasional::shouldRegisterNavigation());
        $this->assertStringEndsWith('/app/units', ListUnits::getUrl());
        $this->assertStringEndsWith('/app/stock-gudang-siap-edar-nasional', StockGudangSiapEdarNasional::getUrl());
    }
}
