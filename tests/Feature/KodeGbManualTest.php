<?php

namespace Tests\Feature;

use App\Models\BarangVarian;
use App\Models\Gudang;
use App\Models\Unit;
use App\Support\PengambilanBuffer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Pengujian Kode GB manual dari sticker (bukan auto-generate).
 */
class KodeGbManualTest extends TestCase
{
    use RefreshDatabase;

    private function ambilDenganManual(Gudang $buffer, BarangVarian $varian, array $items): void
    {
        PengambilanBuffer::simpan([
            'tanggal' => now()->toDateString(),
            'gudang_buffer_id' => $buffer->id,
            'gudang_siap_edar_id' => Gudang::factory()->create()->id,
            'no_po_pabrik' => 'PO-TEST-MANUAL',
        ], $items);
    }

    public function test_kode_gb_manual_dipakai_persis(): void
    {
        $buffer = Gudang::factory()->buffer()->create();
        $varian = BarangVarian::factory()->create();
        PengambilanBuffer::tambahStok($buffer->id, $varian->id, 3);

        $this->ambilDenganManual($buffer, $varian, [
            ['barang_varian_id' => $varian->id, 'qty' => 2, 'kode_gb' => 'GB-123, GB-456'],
        ]);

        $this->assertDatabaseHas('units', ['kode_gb' => 'GB-123']);
        $this->assertDatabaseHas('units', ['kode_gb' => 'GB-456']);
        // stok berkurang 2
        $this->assertSame(1, \App\Models\BufferStock::query()->value('qty'));
    }

    public function test_baris_tanpa_kode_gb_masih_auto(): void
    {
        $buffer = Gudang::factory()->buffer()->create();
        $varian = BarangVarian::factory()->create();
        PengambilanBuffer::tambahStok($buffer->id, $varian->id, 2);

        $this->ambilDenganManual($buffer, $varian, [
            ['barang_varian_id' => $varian->id, 'qty' => 2],
        ]);

        $kode = Unit::query()->where('barang_varian_id', $varian->id)->pluck('kode_gb');
        $this->assertCount(2, $kode);
        $this->assertStringStartsWith('GB-0000', $kode->first());
    }

    public function test_jumlah_kode_manual_harus_sama_qty(): void
    {
        $buffer = Gudang::factory()->buffer()->create();
        $varian = BarangVarian::factory()->create();
        PengambilanBuffer::tambahStok($buffer->id, $varian->id, 5);

        try {
            $this->ambilDenganManual($buffer, $varian, [
                ['barang_varian_id' => $varian->id, 'qty' => 3, 'kode_gb' => 'GB-1, GB-2'],
            ]);
            $this->fail('harusnya ditolak: jumlah kode tidak sama dengan qty');
        } catch (ValidationException) {
            $this->assertSame(5, \App\Models\BufferStock::query()->value('qty'), 'stok tidak boleh berubah');
        }
    }

    public function test_kode_gb_manual_harus_unik(): void
    {
        $buffer = Gudang::factory()->buffer()->create();
        $varian = BarangVarian::factory()->create();
        PengambilanBuffer::tambahStok($buffer->id, $varian->id, 5);

        $this->ambilDenganManual($buffer, $varian, [
            ['barang_varian_id' => $varian->id, 'qty' => 1, 'kode_gb' => 'GB-DUP'],
        ]);

        try {
            $this->ambilDenganManual($buffer, $varian, [
                ['barang_varian_id' => $varian->id, 'qty' => 1, 'kode_gb' => 'GB-DUP'],
            ]);
            $this->fail('harusnya ditolak: kode GB kembar');
        } catch (ValidationException) {
            $this->assertSame(4, \App\Models\BufferStock::query()->value('qty'), 'stok tidak boleh berubah');
        }
    }
}
