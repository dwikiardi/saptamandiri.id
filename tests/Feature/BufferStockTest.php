<?php

namespace Tests\Feature;

use App\Enums\StatusUnit;
use App\Enums\TipeMutasi;
use App\Enums\TipeMutasiBuffer;
use App\Models\BarangVarian;
use App\Models\BufferRequest;
use App\Models\BufferStock;
use App\Models\BufferStockMovement;
use App\Models\Gudang;
use App\Models\Unit;
use App\Models\User;
use App\Support\KodeGb;
use App\Support\PengambilanBuffer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

/**
 * Buffer stock — Plan §2 (Form Pengambilan Buffer Stock).
 *
 * Yang dikunci di sini adalah hal-hal yang paling mahal kalau rusak:
 * atomisitas (stok, dokumen, unit, dan nomor GB harus bergerak bersama),
 * penolakan stok kurang, dan pembatalan yang tidak boleh menghapus penjualan
 * yang sungguh terjadi.
 */
class BufferStockTest extends TestCase
{
    use RefreshDatabase;

    private function buffer(): Gudang
    {
        return Gudang::factory()->buffer()->create();
    }

    private function siapEdar(): Gudang
    {
        return Gudang::factory()->create();
    }

    /**
     * Varian harga seperti di Excel: d1 walker short = Rp 3.411.000.
     */
    private function varian(float $priceList = 3_411_000, float $hargaPokok = 1_000_000): BarangVarian
    {
        return BarangVarian::factory()->create([
            'nama_varian' => 'D1 Walker 11 inch (Short)',
            'price_list' => $priceList,
            'harga_pokok' => $hargaPokok,
        ]);
    }

    private function isiStok(Gudang $buffer, BarangVarian $varian, int $qty): BufferStock
    {
        PengambilanBuffer::tambahStok($buffer->id, $varian->id, $qty);

        return BufferStock::query()
            ->where('gudang_id', $buffer->id)
            ->where('barang_varian_id', $varian->id)
            ->firstOrFail();
    }

    /**
     * Simpan pengambilan. Barang keluar langsung diterima, unit langsung Ready.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @param  array<string, mixed>  $data
     */
    private function ambil(Gudang $buffer, Gudang $tujuan, array $items, array $data = []): BufferRequest
    {
        $request = PengambilanBuffer::simpan(array_merge([
            'tanggal' => now()->toDateString(),
            'gudang_buffer_id' => $buffer->id,
            'gudang_siap_edar_id' => $tujuan->id,
            'no_po_pabrik' => 'PO/BUFFER/1',
        ], $data), $items);

        return $request;
    }

    // ------------------------------------------------------------------
    // Stok masuk
    // ------------------------------------------------------------------

    public function test_stok_masuk_menambah_qty_dan_meninggalkan_riwayat(): void
    {
        $buffer = $this->buffer();
        $varian = $this->varian();

        $stok = $this->isiStok($buffer, $varian, 156);

        $this->assertSame(156, $stok->qty);

        $riwayat = BufferStockMovement::query()->where('buffer_stock_id', $stok->id)->get();

        $this->assertCount(1, $riwayat);
        $this->assertSame(TipeMutasiBuffer::Masuk, $riwayat->first()->tipe);
        $this->assertSame(0, $riwayat->first()->qty_sebelum);
        $this->assertSame(156, $riwayat->first()->qty_sesudah);
    }

    public function test_stok_masuk_berulang_menumpuk_di_baris_yang_sama(): void
    {
        $buffer = $this->buffer();
        $varian = $this->varian();

        $stok = $this->isiStok($buffer, $varian, 100);
        PengambilanBuffer::tambahStok($buffer->id, $varian->id, 56);

        $this->assertSame(1, BufferStock::query()->count(), 'Stok sejenis tidak boleh bikin baris baru.');
        $this->assertSame(156, $stok->fresh()->qty);
    }

    // ------------------------------------------------------------------
    // Pengambilan → unit lahir
    // ------------------------------------------------------------------

    public function test_pengambilan_memotong_stok_dan_melahirkan_unit_dengan_rentang_kode_gb(): void
    {
        $buffer = $this->buffer();
        $tujuan = $this->siapEdar();
        $varian = $this->varian();

        $stok = $this->isiStok($buffer, $varian, 5);

        $request = $this->ambil($buffer, $tujuan, [[
            'barang_varian_id' => $varian->id,
            'qty' => 3,
            'rt_lt_univ' => 'Univ',
            'size' => 'Short',
        ]]);

        // Nomor dokumen otomatis, counter terpisah M/K.
        $this->assertSame('K01.'.now()->format('m.y'), $request->no);

        // Stok turun 3, riwayatnya lengkap.
        $this->assertSame(2, $stok->fresh()->qty);

        $baris = $request->items()->firstOrFail();
        $this->assertSame(3, $baris->qty);
        $this->assertSame('GB-00001', $baris->kode_gb_awal);
        $this->assertSame('GB-00003', $baris->kode_gb_akhir);

        // Tiga unit fisik lahir di gudang TUJUAN (bukan di buffer).
        $unit = Unit::query()->orderBy('kode_gb')->get();
        $this->assertCount(3, $unit);
        $this->assertSame(['GB-00001', 'GB-00002', 'GB-00003'], $unit->pluck('kode_gb')->all());
        $this->assertSame([$tujuan->id], $unit->pluck('gudang_id')->unique()->all());
        $this->assertSame([StatusUnit::Ready], $unit->pluck('status')->unique()->all());

        // Detail fisik ikut baris rincian, bukan hilang.
        $this->assertSame('Univ', $unit->first()->rt_lt_univ);
        $this->assertSame('Short', $unit->first()->size);
        $this->assertSame('PO/BUFFER/1', $unit->first()->no_po_pabrik);

        // Jejak audit per unit: pindah dari buffer ke siap edar.
        $this->assertSame(
            TipeMutasi::Pindah,
            $unit->first()->mutasi()->firstOrFail()->tipe,
        );
    }

    public function test_unit_hasil_pengambilan_memakai_snapshot_harga_varian(): void
    {
        $buffer = $this->buffer();
        $tujuan = $this->siapEdar();
        $varian = $this->varian(priceList: 3_411_000, hargaPokok: 1_000_000);

        $this->isiStok($buffer, $varian, 5);
        $this->ambil($buffer, $tujuan, [['barang_varian_id' => $varian->id, 'qty' => 1]]);

        $unit = Unit::query()->firstOrFail();

        $this->assertEquals(3_411_000, (float) $unit->price_list);
        $this->assertEquals(1_000_000, (float) $unit->harga_pokok);
    }

    public function test_qty_stok_selalu_sama_dengan_riwayat_terakhir(): void
    {
        $buffer = $this->buffer();
        $tujuan = $this->siapEdar();
        $varian = $this->varian();

        $stok = $this->isiStok($buffer, $varian, 10);
        $this->ambil($buffer, $tujuan, [['barang_varian_id' => $varian->id, 'qty' => 4]]);
        $this->ambil($buffer, $tujuan, [['barang_varian_id' => $varian->id, 'qty' => 1]]);

        $terakhir = BufferStockMovement::query()
            ->where('buffer_stock_id', $stok->id)
            ->orderByDesc('id')
            ->firstOrFail();

        $this->assertSame($stok->fresh()->qty, $terakhir->qty_sesudah);
        $this->assertSame(5, $stok->fresh()->qty);
        $this->assertSame(TipeMutasiBuffer::Keluar, $terakhir->tipe);
    }

    // ------------------------------------------------------------------
    // Penolakan
    // ------------------------------------------------------------------

    public function test_pengambilan_melebihi_stok_ditolak_dan_tidak_mengubah_apa_pun(): void
    {
        $buffer = $this->buffer();
        $tujuan = $this->siapEdar();
        $varian = $this->varian();

        $stok = $this->isiStok($buffer, $varian, 2);

        try {
            $this->ambil($buffer, $tujuan, [['barang_varian_id' => $varian->id, 'qty' => 3]]);
            $this->fail('Pengambilan melebihi stok seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('tidak cukup', collect($e->errors())->flatten()->first());
        }

        $this->assertSame(2, $stok->fresh()->qty);
        $this->assertSame(0, Unit::query()->count());
        $this->assertSame(0, BufferRequest::query()->count());
    }

    public function test_qty_nol_ditolak(): void
    {
        $buffer = $this->buffer();
        $tujuan = $this->siapEdar();
        $varian = $this->varian();

        $this->isiStok($buffer, $varian, 5);

        $this->expectException(ValidationException::class);

        $this->ambil($buffer, $tujuan, [['barang_varian_id' => $varian->id, 'qty' => 0]]);
    }

    public function test_pengambilan_tanpa_baris_ditolak(): void
    {
        $buffer = $this->buffer();
        $tujuan = $this->siapEdar();

        $this->expectException(ValidationException::class);

        $this->ambil($buffer, $tujuan, []);
    }

    /**
     * Ini tes atomisitas yang paling penting.
     *
     * Baris pertama memakan nomor Kode GB dan memotong stok, baris kedua gagal
     * (stok kurang). Kalau transaksinya bocor, akibatnya dua-duanya mengerikan:
     * nomor GB terbuang tanpa unit, atau stok baris pertama sudah terpotong
     * padahal dokumennya batal.
     */
    public function test_kegagalan_di_baris_kedua_membatalkan_seluruh_dokumen(): void
    {
        $buffer = $this->buffer();
        $tujuan = $this->siapEdar();

        $cukup = $this->varian(priceList: 3_411_000);
        $kurang = $this->varian(priceList: 2_720_000);

        $stokCukup = $this->isiStok($buffer, $cukup, 10);
        $stokKurang = $this->isiStok($buffer, $kurang, 1);

        try {
            $this->ambil($buffer, $tujuan, [
                ['barang_varian_id' => $cukup->id, 'qty' => 5],
                ['barang_varian_id' => $kurang->id, 'qty' => 9],
            ]);
            $this->fail('Baris kedua seharusnya ditolak.');
        } catch (ValidationException) {
            // diharapkan
        }

        $this->assertSame(10, $stokCukup->fresh()->qty, 'Stok baris pertama harus utuh kembali.');
        $this->assertSame(1, $stokKurang->fresh()->qty);
        $this->assertSame(0, Unit::query()->count(), 'Tidak boleh ada unit setengah jadi.');
        $this->assertSame(0, BufferRequest::query()->count());
        $this->assertSame(0, KodeGb::terakhir(), 'Nomor Kode GB yang terpesan harus ikut dibatalkan.');
    }

    // ------------------------------------------------------------------
    // Rentang Kode GB
    // ------------------------------------------------------------------

    public function test_rentang_kode_gb_berurutan_dan_berikutnya_tetap_satu_nomor(): void
    {
        $rentang = KodeGb::rentang(4);

        $this->assertSame('GB-00001', $rentang['awal']);
        $this->assertSame('GB-00004', $rentang['akhir']);
        $this->assertSame(1, $rentang['nomor_awal']);
        $this->assertSame(4, $rentang['nomor_akhir']);

        // berikutnya() memakai jalur yang sama, jadi ia lanjut setelah blok.
        $this->assertSame('GB-00005', KodeGb::berikutnya());
        $this->assertSame(5, KodeGb::terakhir());
    }

    /**
     * Regresi produksi: tabel gb_sequences sudah berisi baris lain (sisa
     * percobaan/manual), sehingga auto-increment BUKAN 1. Versi lama memakai
     * GbSequence::firstOrCreate(['id' => 1]) yang membuang `id` karena tidak
     * fillable — hasilnya baris baru bernomor 0 setiap panggilan dan semua unit
     * mendapat GB-00001, lalu tabrakan unique index pada unit kedua.
     */
    public function test_kode_gb_tetap_benar_saat_tabel_sequence_punya_baris_lain(): void
    {
        DB::table('gb_sequences')->insert([
            ['id' => 2, 'last_number' => 0],
            ['id' => 3, 'last_number' => 0],
        ]);

        $this->assertSame('GB-00001', KodeGb::berikutnya());
        $this->assertSame('GB-00002', KodeGb::berikutnya());

        // Baris counter tetap satu (id = 1), bukan menumpuk baris baru.
        $this->assertSame(1, DB::table('gb_sequences')->where('id', 1)->count());
        $this->assertSame(2, KodeGb::terakhir());
    }

    // ------------------------------------------------------------------
    // Pembatalan
    // ------------------------------------------------------------------

    public function test_pembatalan_mengembalikan_stok_dan_membatalkan_unit(): void
    {
        $buffer = $this->buffer();
        $tujuan = $this->siapEdar();
        $varian = $this->varian();

        $stok = $this->isiStok($buffer, $varian, 10);
        $request = $this->ambil($buffer, $tujuan, [['barang_varian_id' => $varian->id, 'qty' => 4]]);

        $this->assertSame(6, $stok->fresh()->qty);

        PengambilanBuffer::batalkan($request);

        $this->assertSame(10, $stok->fresh()->qty, 'Stok harus kembali penuh.');
        $this->assertSame(0, Unit::query()->count(), 'Unit hasil pengambilan yang dibatalkan harus hilang.');
        $this->assertSoftDeleted($request);

        // Riwayat penyesuaian tetap ada — jejaknya tidak dihapus.
        $this->assertSame(
            1,
            BufferStockMovement::query()->where('tipe', TipeMutasiBuffer::Penyesuaian)->count(),
        );
    }

    public function test_pembatalan_ditolak_kalau_unit_hasilnya_sudah_terjual(): void
    {
        $buffer = $this->buffer();
        $tujuan = $this->siapEdar();
        $varian = $this->varian();

        $stok = $this->isiStok($buffer, $varian, 10);
        $request = $this->ambil($buffer, $tujuan, [['barang_varian_id' => $varian->id, 'qty' => 2]]);

        // Salah satu unit sudah jalan (terjual) — membatalkan berarti menghapus
        // jejak penjualan yang sungguh terjadi.
        Unit::query()->firstOrFail()->update(['status' => StatusUnit::MenungguAdmin]);

        try {
            PengambilanBuffer::batalkan($request);
            $this->fail('Pembatalan seharusnya ditolak.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('tidak bisa dibatalkan', collect($e->errors())->flatten()->first());
        }

        $this->assertSame(8, $stok->fresh()->qty, 'Stok tidak boleh berubah saat pembatalan ditolak.');
        $this->assertSame(2, Unit::query()->count());
        $this->assertNotSoftDeleted($request);
    }

    // ------------------------------------------------------------------
    // Penyesuaian
    // ------------------------------------------------------------------

    public function test_penyesuaian_menyetel_qty_ke_angka_baru_dan_dicatat_terpisah(): void
    {
        $buffer = $this->buffer();
        $varian = $this->varian();

        $stok = $this->isiStok($buffer, $varian, 156);

        PengambilanBuffer::sesuaikan($stok->id, 150);

        $this->assertSame(150, $stok->fresh()->qty);

        $terakhir = BufferStockMovement::query()->orderByDesc('id')->firstOrFail();
        $this->assertSame(TipeMutasiBuffer::Penyesuaian, $terakhir->tipe);
        $this->assertSame(156, $terakhir->qty_sebelum);
        $this->assertSame(150, $terakhir->qty_sesudah);
    }

    public function test_penyesuaian_ke_angka_minus_ditolak(): void
    {
        $buffer = $this->buffer();
        $varian = $this->varian();

        $stok = $this->isiStok($buffer, $varian, 5);

        $this->expectException(ValidationException::class);

        PengambilanBuffer::sesuaikan($stok->id, -1);
    }
}
