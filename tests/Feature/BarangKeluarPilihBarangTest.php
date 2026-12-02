<?php

namespace Tests\Feature;

use App\Filament\Resources\BufferRequests\Schemas\BufferRequestForm;
use App\Filament\Resources\BufferStocks\Pages\ListBufferStocks;
use App\Models\Barang;
use App\Models\BarangVarian;
use App\Models\BufferRequest;
use App\Models\BufferStock;
use App\Models\Gudang;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Modal Barang Keluar memakai BufferRequestForm::fields() — jadi bentuk
 * barisnya harus sama dengan Barang Masuk: Nama Barang, RT/LT/Univ, Size
 * (dropdown saling mengikuti), Brand otomatis, lalu qty.
 */
class BarangKeluarPilihBarangTest extends TestCase
{
    use RefreshDatabase;

    private function varian(Barang $barang, string $tipe, string $size): BarangVarian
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

    public function test_dropdown_jenis_dan_size_mengikuti_barang(): void
    {
        $barang = Barang::factory()->create(['nama' => 'AFO Leaf Spring', 'brand' => 'KEBO']);
        $this->varian($barang, 'RT', 'S');
        $this->varian($barang, 'RT', 'M');
        $this->varian($barang, 'LT', 'S');

        $this->assertSame(
            ['RT', 'LT'],
            array_keys(BufferRequestForm::pilihan($barang->id, null)),
        );

        $this->assertSame(
            ['S', 'M'],
            array_keys(BufferRequestForm::pilihan($barang->id, 'RT')),
        );

        $this->assertSame([], BufferRequestForm::pilihan(null, null));
    }

    public function test_varian_diturunkan_dari_barang_jenis_size(): void
    {
        $barang = Barang::factory()->create(['nama' => 'AFO Leaf Spring']);
        $rtS = $this->varian($barang, 'RT', 'S');

        $this->assertSame($rtS->id, BufferRequestForm::varianSah([
            'barang_id' => $barang->id,
            'rt_lt_univ' => 'RT',
            'size' => 'S',
            // id karangan dari form harus DIABAIKAN.
            'barang_varian_id' => 999999,
        ]));

        $this->assertNull(BufferRequestForm::varianSah([
            'barang_id' => $barang->id,
            'rt_lt_univ' => 'Univ',
            'size' => 'S',
        ]));
    }

    public function test_modal_barang_keluar_menyimpan_stok_lewat_dropdown(): void
    {
        $buffer = Gudang::factory()->buffer()->create();
        $tujuan = Gudang::factory()->create(['tipe' => \App\Enums\GudangTipe::SiapEdar]);

        $barang = Barang::factory()->create(['nama' => 'AFO Leaf Spring', 'brand' => 'KEBO']);
        $rtS = $this->varian($barang, 'RT', 'S');

        \App\Support\PengambilanBuffer::tambahStok($buffer->id, $rtS->id, 10, [
            'tanggal' => now()->toDateString(),
        ]);

        Livewire::actingAs(User::factory()->supervisor()->create())
            ->test(ListBufferStocks::class)
            ->mountAction('barangKeluar')
            ->fillForm([
                'tanggal' => now()->toDateString(),
                'gudang_buffer_id' => $buffer->id,
                'gudang_siap_edar_id' => $tujuan->id,
                'items' => [
                    [
                        'barang_id' => $barang->id,
                        'rt_lt_univ' => 'RT',
                        'size' => 'S',
                    ],
                ],
            ])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $this->assertSame(
            9,
            BufferStock::qtyUntuk($buffer->id, $rtS->id),
            'Modal Barang Keluar harus memotong stok varian yang dipilih lewat dropdown (1 baris = 1 pcs).',
        );

        $dokumen = BufferRequest::query()->firstOrFail();
        $this->assertSame($rtS->id, (int) $dokumen->items()->firstOrFail()->barang_varian_id);
    }
}
