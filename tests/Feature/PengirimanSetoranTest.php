<?php

namespace Tests\Feature;

use App\Enums\HasilPengiriman;
use App\Enums\StatusPembayaran;
use App\Enums\StatusPengiriman;
use App\Enums\StatusSetoran;
use App\Enums\StatusUnit;
use App\Models\BarangVarian;
use App\Models\BufferStock;
use App\Models\Customer;
use App\Models\Gudang;
use App\Models\Marketing;
use App\Models\Pengiriman;
use App\Models\Setoran;
use App\Models\Unit;
use App\Support\PengambilanBuffer;
use App\Support\PengirimanCabang;
use App\Support\SetoranSales;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Pengiriman ekspedisi + setoran sales (alur baru).
 */
class PengirimanSetoranTest extends TestCase
{
    use RefreshDatabase;

    private function siapkanUnit(int $qty = 3): array
    {
        $buffer = Gudang::factory()->buffer()->create();
        $tujuan = Gudang::factory()->create();
        $varian = BarangVarian::factory()->create();

        PengambilanBuffer::tambahStok($buffer->id, $varian->id, $qty);

        $req = PengambilanBuffer::simpan([
            'tanggal' => now()->toDateString(),
            'gudang_buffer_id' => $buffer->id,
            'gudang_siap_edar_id' => $tujuan->id,
        ], [
            ['barang_varian_id' => $varian->id, 'qty' => $qty],
        ]);

        return [
            'units' => Unit::query()->orderBy('id')->limit($qty)->get(),
            'gudang' => $tujuan,
            'varian' => $varian,
        ];
    }

    public function test_kirim_mengubah_status_unit_jadi_dikirim(): void
    {
        ['units' => $units, 'gudang' => $gudang] = $this->siapkanUnit(2);

        $p = PengirimanCabang::kirim([
            'tanggal' => now()->toDateString(),
            'gudang_id' => $gudang->id,
        ], $units->pluck('id')->all());

        $this->assertSame(StatusPengiriman::Dikirim, $p->status);
        $this->assertStringStartsWith('PK-', $p->no);

        foreach ($units->pluck('id') as $id) {
            $this->assertSame(StatusUnit::Dikirim, Unit::query()->find($id)->status);
        }
    }

    public function test_lapor_laku_dan_tidak_laku(): void
    {
        ['units' => $units, 'gudang' => $gudang] = $this->siapkanUnit(2);

        $p = PengirimanCabang::kirim([
            'tanggal' => now()->toDateString(),
            'gudang_id' => $gudang->id,
        ], $units->pluck('id')->all());

        $ids = $p->items()->orderBy('id')->pluck('id');
        PengirimanCabang::lapor($p, [
            $ids[0] => 'laku',
            $ids[1] => 'tidak_laku',
        ]);

        $p->refresh();

        $this->assertSame(StatusPengiriman::Selesai, $p->status);
        $this->assertSame(1, $p->totalLaku());

        $laku = Unit::query()->find($units[0]->id);
        $balik = Unit::query()->find($units[1]->id);

        $this->assertSame(StatusUnit::Terjual, $laku->status);
        // Laku lewat ekspedisi = fase admin dulu (status terjual alat),
        // belum ditagih ke sales.
        $this->assertSame(StatusPembayaran::BelumDiproses, $laku->status_pembayaran);
        $this->assertSame(StatusUnit::Ready, $balik->status);
    }

    public function test_kirim_only_ready_ditolak(): void
    {
        ['units' => $units, 'gudang' => $gudang] = $this->siapkanUnit(1);

        $this->expectException(ValidationException::class);

        PengirimanCabang::kirim([
            'tanggal' => now()->toDateString(),
            'gudang_id' => $gudang->id,
        ], [999999]);
    }

    public function test_tagih_setoran_menggabungkan_banyak_gb(): void
    {
        ['units' => $units, 'gudang' => $gudang] = $this->siapkanUnit(3);

        $marketing = Marketing::factory()->create();

        $unitIds = $units->pluck('id');
        Unit::query()->whereIn('id', $unitIds)->update([
            'status' => StatusUnit::Terjual->value,
            'status_pembayaran' => StatusPembayaran::MenungguSetoran->value,
            'marketing_id' => $marketing->id,
            'tgl_terjual' => now()->toDateString(),
        ]);

        $setoran = SetoranSales::tagih([
            'marketing_id' => $marketing->id,
            'periode_mulai' => now()->startOfWeek()->toDateString(),
            'periode_akhir' => now()->endOfWeek()->toDateString(),
            'catatan' => 'minggu ini',
        ]);

        // tagih() = dokumen tagihan lama, uangnya belum masuk.
        $this->assertSame(StatusSetoran::Pending, $setoran->status);
        $this->assertSame(3, $setoran->jumlah_gb);
        $this->assertSame(3, $setoran->items()->count());
        $this->assertStringStartsWith('ST-', $setoran->no);
    }

    public function test_terima_bukti_transfer_menutup_semua_gb(): void
    {
        ['units' => $units, 'gudang' => $gudang] = $this->siapkanUnit(2);

        $marketing = Marketing::factory()->create();

        Unit::query()->whereIn('id', $units->pluck('id'))->update([
            'status' => StatusUnit::Terjual->value,
            'status_pembayaran' => StatusPembayaran::MenungguSetoran->value,
            'marketing_id' => $marketing->id,
            'tgl_terjual' => now()->toDateString(),
        ]);

        $setoran = SetoranSales::tagih([
            'marketing_id' => $marketing->id,
            'periode_mulai' => now()->startOfWeek()->toDateString(),
            'periode_akhir' => now()->endOfWeek()->toDateString(),
        ]);

        SetoranSales::terima($setoran, 'setoran-bukti/dummy.jpg');

        $setoran->refresh();

        $this->assertSame(StatusSetoran::Lunas, $setoran->status);

        foreach ($units->pluck('id') as $id) {
            $this->assertSame(StatusPembayaran::SudahTransfer, Unit::query()->find($id)->status_pembayaran);
        }
    }

    public function test_terima_dua_kali_ditolak(): void
    {
        ['units' => $units, 'gudang' => $gudang] = $this->siapkanUnit(1);

        $marketing = Marketing::factory()->create();

        Unit::query()->whereIn('id', $units->pluck('id'))->update([
            'status' => StatusUnit::Terjual->value,
            'status_pembayaran' => StatusPembayaran::MenungguSetoran->value,
            'marketing_id' => $marketing->id,
            'tgl_terjual' => now()->toDateString(),
        ]);

        $setoran = SetoranSales::tagih([
            'marketing_id' => $marketing->id,
            'periode_mulai' => now()->startOfWeek()->toDateString(),
            'periode_akhir' => now()->endOfWeek()->toDateString(),
        ]);

        SetoranSales::terima($setoran, 'setoran-bukti/a.jpg');

        $this->expectException(ValidationException::class);

        SetoranSales::terima($setoran, 'setoran-bukti/b.jpg');
    }
}
