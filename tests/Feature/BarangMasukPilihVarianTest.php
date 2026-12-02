<?php

namespace Tests\Feature;

use App\Filament\Resources\BufferStocks\Actions\BarangMasukAction;
use App\Filament\Resources\BufferStocks\Pages\ListBufferStocks;
use App\Models\Barang;
use App\Models\BufferStock;
use App\Models\BarangVarian;
use App\Models\Gudang;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Modal Barang Masuk: pilih BARANG (kode — nama), lalu RT/LT/Univ dan Size
 * dari dropdown yang daftarnya mengikuti barang terpilih. Varian yang disimpan
 * diturunkan dari kombinasi barang + jenis + size; brand terisi otomatis.
 */
class BarangMasukPilihVarianTest extends TestCase
{
    use RefreshDatabase;

    private function isiVarian(Barang $barang, string $tipe, string $size): BarangVarian
    {
        return BarangVarian::create([
            'barang_id' => $barang->id,
            'kode_varian' => 'MAF0002',
            'nama_varian' => 'AFO Leaf Spring',
            'tipe_excel' => $tipe,
            'size' => $size,
            'aktif' => true,
        ]);
    }

    public function test_pilih_barang_jenis_size_lalu_qty(): void
    {
        $gudang = Gudang::factory()->buffer()->create();

        $barang = Barang::factory()->create([
            'nama' => 'AFO Leaf Spring',
            'keterangan' => 'MAF0002 - AFO Leaf Spring',
            'brand' => 'KEBO',
        ]);

        $rtS = $this->isiVarian($barang, 'RT', 'S');
        $this->isiVarian($barang, 'RT', 'M');
        $this->isiVarian($barang, 'LT', 'S');

        Livewire::actingAs(User::factory()->supervisor()->create())
            ->test(ListBufferStocks::class)
            ->mountAction('barangMasuk')
            ->fillForm([
                'items' => [
                    [
                        'barang_id' => $barang->id,
                        'rt_lt_univ' => 'RT',
                        'size' => 'S',
                        'qty' => 7,
                    ],
                ],
            ])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertSame(
            7,
            BufferStock::qtyUntuk($gudang->id, $rtS->id),
            'Kombinasi barang + RT/LT/Univ + Size harus menunjuk varian yang benar.',
        );
    }

    public function test_dropdown_jenis_dan_size_mengikuti_barang(): void
    {
        $barang = Barang::factory()->create(['nama' => 'AFO Leaf Spring', 'brand' => 'KEBO']);

        $this->isiVarian($barang, 'RT', 'S');
        $this->isiVarian($barang, 'RT', 'M');
        $this->isiVarian($barang, 'LT', 'S');

        // Jenis: hanya yang ada di barang ini, urut RT → LT (Univ tidak ada).
        $this->assertSame(
            ['RT', 'LT'],
            array_keys(BarangMasukAction::pilihan($barang->id, null)),
            'Jenis harus hanya yang ada di barang itu, urut RT → LT.',
        );

        // Size mengikuti jenis terpilih, urut master varian (S lalu M).
        $this->assertSame(
            ['S', 'M'],
            array_keys(BarangMasukAction::pilihan($barang->id, 'RT')),
            'Size harus mengikuti jenis terpilih, urut master, bukan abjad.',
        );

        $this->assertSame(
            [],
            BarangMasukAction::pilihan(null, null),
            'Barang belum dipilih → daftar jenis kosong.',
        );
    }

    public function test_kombinasi_tanpa_varian_ditolak(): void
    {
        Gudang::factory()->buffer()->create();

        $barang = Barang::factory()->create(['nama' => 'AFO Leaf Spring']);
        $this->isiVarian($barang, 'RT', 'S');

        Livewire::actingAs(User::factory()->supervisor()->create())
            ->test(ListBufferStocks::class)
            ->mountAction('barangMasuk')
            ->fillForm([
                'items' => [
                    // Univ tidak ada di master barang ini.
                    ['barang_id' => $barang->id, 'rt_lt_univ' => 'Univ', 'size' => 'S', 'qty' => 2],
                ],
            ])
            ->callMountedAction()
            ->assertHasActionErrors();

        $this->assertSame(0, (int) BufferStock::query()->sum('qty'));
    }
}
