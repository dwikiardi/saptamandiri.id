<?php

namespace Tests\Feature;

use App\Filament\Resources\BufferStocks\Pages\ListBufferStocks;
use App\Models\Barang;
use App\Models\BarangVarian;
use App\Models\BufferRequest;
use App\Models\Gudang;
use App\Models\Unit;
use App\Models\User;
use App\Support\PengambilanBuffer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Lot Number pada Barang Keluar: diisi manual seperti No. PO Pabrik, duduk
 * tepat di bawahnya di form, tersimpan di dokumen, dan ikut turun ke unit yang
 * lahir — supaya nomor lot bisa ditelusuri sampai barang fisiknya.
 */
class LotNumberBarangKeluarTest extends TestCase
{
    use RefreshDatabase;

    public function test_modal_barang_keluar_menyimpan_lot_number_dan_menurunkannya_ke_unit(): void
    {
        $buffer = Gudang::factory()->buffer()->create();
        $tujuan = Gudang::factory()->create(['tipe' => \App\Enums\GudangTipe::SiapEdar]);

        $barang = Barang::factory()->create(['nama' => 'AFO Leaf Spring', 'brand' => 'KEBO']);
        $varian = BarangVarian::factory()->create([
            'barang_id' => $barang->id,
            'tipe_excel' => 'RT',
            'size' => 'S',
        ]);

        PengambilanBuffer::tambahStok($buffer->id, $varian->id, 10, [
            'tanggal' => now()->toDateString(),
        ]);

        Livewire::actingAs(User::factory()->supervisor()->create())
            ->test(ListBufferStocks::class)
            ->mountAction('barangKeluar')
            ->fillForm([
                'tanggal' => now()->toDateString(),
                'no_po_pabrik' => 'PO/BUFFER/9',
                'lot_number' => 'LOT-2026-11',
                'gudang_buffer_id' => $buffer->id,
                'gudang_siap_edar_id' => $tujuan->id,
                'items' => [
                    [
                        'barang_id' => $barang->id,
                        'rt_lt_univ' => 'RT',
                        'size' => 'S',
                        'no_po_pabrik' => 'PO/BUFFER/9',
                        'lot_number' => 'LOT-2026-11',
                    ],
                ],
            ])
            ->callMountedAction()
            ->assertHasNoActionErrors();

        $dokumen = BufferRequest::query()->firstOrFail();

        $this->assertSame('LOT-2026-11', $dokumen->items()->firstOrFail()->lot_number);
        $this->assertSame('PO/BUFFER/9', $dokumen->items()->firstOrFail()->no_po_pabrik);
        $this->assertSame('LOT-2026-11', Unit::query()->firstOrFail()->lot_number);
        $this->assertSame('PO/BUFFER/9', Unit::query()->firstOrFail()->no_po_pabrik);
    }

    public function test_lot_number_boleh_dikosongkan(): void
    {
        $buffer = Gudang::factory()->buffer()->create();
        $tujuan = Gudang::factory()->create(['tipe' => \App\Enums\GudangTipe::SiapEdar]);

        $barang = Barang::factory()->create(['nama' => 'AFO Leaf Spring']);
        $varian = BarangVarian::factory()->create([
            'barang_id' => $barang->id,
            'tipe_excel' => 'RT',
            'size' => 'S',
        ]);

        PengambilanBuffer::tambahStok($buffer->id, $varian->id, 5, [
            'tanggal' => now()->toDateString(),
        ]);

        $dokumen = PengambilanBuffer::simpan([
            'tanggal' => now()->toDateString(),
            'gudang_buffer_id' => $buffer->id,
            'gudang_siap_edar_id' => $tujuan->id,
        ], [
            ['barang_id' => $barang->id, 'barang_varian_id' => $varian->id, 'rt_lt_univ' => 'RT', 'size' => 'S', 'qty' => 2],
        ]);

        $this->assertNull($dokumen->lot_number);
        $this->assertNull($dokumen->items()->firstOrFail()->lot_number);
        $this->assertNull(Unit::query()->firstOrFail()->lot_number);
    }
}
