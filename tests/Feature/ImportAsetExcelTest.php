<?php

namespace Tests\Feature;

use App\Enums\StatusPembayaran;
use App\Enums\StatusUnit;
use App\Enums\ViaPenjualan;
use App\Models\BarangVarian;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Database\Seeders\ImportAsetExcelSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Impor 13 unit dari Excel klien.
 *
 * Yang dijaga di sini bukan cuma "13 baris masuk", tapi bahwa ANGKA-nya sama
 * dengan Excel. Impor yang berhasil tapi nominalnya melenceng lebih berbahaya
 * daripada impor yang gagal — tidak ada yang menyadarinya sampai laporan
 * keuangan dipertanyakan.
 */
class ImportAsetExcelTest extends TestCase
{
    use RefreshDatabase;

    private function impor(): void
    {
        // Master data (46 varian, 11 gudang, 18 marketing, 177 PT/RS) harus ada
        // lebih dulu — seeder impor mencocokkan kode varian & nama gudang ke
        // master, bukan menciptakannya. DatabaseSeeder idempotent, jadi aman.
        $this->seed(DatabaseSeeder::class);
        $this->seed(ImportAsetExcelSeeder::class);
    }

    public function test_tidak_menambah_data_master(): void
    {
        // Baseline diambil SETELAH master di-seed — kalau diambil sebelum,
        // yang terukur justru seeder master, bukan seeder impor.
        $this->seed(DatabaseSeeder::class);

        $sebelum = [
            'varian' => BarangVarian::query()->count(),
            'gudang' => \App\Models\Gudang::query()->count(),
            'marketing' => \App\Models\Marketing::query()->count(),
            'customer' => \App\Models\Customer::query()->count(),
            'user' => User::query()->count(),
        ];

        $this->seed(ImportAsetExcelSeeder::class);

        $this->assertSame($sebelum['varian'], BarangVarian::query()->count());
        $this->assertSame($sebelum['gudang'], \App\Models\Gudang::query()->count());
        $this->assertSame($sebelum['marketing'], \App\Models\Marketing::query()->count());
        $this->assertSame($sebelum['customer'], \App\Models\Customer::query()->count());
        $this->assertSame($sebelum['user'], User::query()->count());
    }

    public function test_mengimpor_13_unit_dengan_kode_gb_asli(): void
    {
        $this->impor();

        $kode = Unit::query()->orderBy('kode_gb')->pluck('kode_gb')->all();

        $this->assertCount(13, $kode);
        $this->assertContains('GB-1234', $kode);
        $this->assertContains('GB-124', $kode);
        $this->assertContains('GB-986', $kode);
        $this->assertContains('GB-2096', $kode);
        $this->assertContains('GB-3219', $kode);
    }

    public function test_5_kode_gb_tanpa_barang_tidak_diimpor(): void
    {
        $this->impor();

        foreach (['GB-3208', 'GB-3210', 'GB-3214', 'GB-3216', 'GB-3218'] as $kode) {
            $this->assertNull(
                Unit::withTrashed()->where('kode_gb', $kode)->first(),
                "{$kode} seharusnya dilewati karena tidak punya nama barang di Excel"
            );
        }
    }

    public function test_tidak_mengubah_counter_kode_gb(): void
    {
        $this->impor();

        $this->assertSame(
            0,
            \App\Support\KodeGb::terakhir(),
            'Kode GB dari Excel tidak boleh menaikkan counter — input baru tetap mulai dari awal'
        );
    }

    public function test_idempotent_dijalankan_dua_kali(): void
    {
        $this->impor();
        $this->impor();

        $this->assertSame(13, Unit::query()->count());
    }

    /**
     * Angka pembanding diambil langsung dari Excel (nilai ter-cache),
     * bukan dari aplikasi — supaya tes ini benar-benar menguji kesamaan
     * dengan sumber, bukan menguji aplikasi terhadap dirinya sendiri.
     */
    public function test_rumus_regular_sama_dengan_excel(): void
    {
        $this->impor();

        // GB-1234: PL 3.411.000 | setor 2.046.600 | PPN 375.210 | tanpa tim/leader
        $unit = Unit::query()->where('kode_gb', 'GB-1234')->firstOrFail();

        $this->assertSame(ViaPenjualan::Regular, $unit->via);
        $this->assertEquals(3411000, (float) $unit->price_list);
        $this->assertEquals(2046600, (float) $unit->setor_smi);
        $this->assertEquals(774500, (float) $unit->harga_pokok);
        $this->assertEquals(1272100, (float) $unit->profit_smi);
        $this->assertEquals(375210, (float) $unit->nilai_ppn_11_reg);
        $this->assertEquals(341100, (float) $unit->tim_leader_reg);
        $this->assertEquals(2421810, (float) $unit->total_ditransfer_reg);

        // GB-2096: dengan tim/leader → 1.728.000 + 316.800 + 288.000 = 2.332.800
        $unit = Unit::query()->where('kode_gb', 'GB-2096')->firstOrFail();
        $this->assertTrue((bool) $unit->dengan_tim_leader);
        $this->assertEquals(2332800, (float) $unit->total_ditransfer_reg);
    }

    public function test_ppn_rs_manual_gb_124_tidak_tertimpa_nol(): void
    {
        $this->impor();

        $unit = Unit::query()->where('kode_gb', 'GB-124')->firstOrFail();

        // Excel: "Nilai PPn 11% RS" = 450.000 walau Nilai Invoice kosong.
        // Tanpa mode manual, hitungBlokRs() akan menjadikannya 0.
        $this->assertTrue((bool) $unit->ppn_rs_manual);
        $this->assertEquals(450000, (float) $unit->nilai_ppn_11_rs);

        // setor 2.046.600 + ppn 450.000 + timleader 341.100 (dengan tim/leader)
        $this->assertEquals(2837700, (float) $unit->total_ditransfer_rs);
    }

    public function test_status_diturunkan_dari_kelengkapan_bukan_disalin_excel(): void
    {
        $this->impor();

        // Belum terjual → Ready
        $this->assertSame(
            StatusUnit::Ready,
            Unit::query()->where('kode_gb', 'GB-3206')->firstOrFail()->status
        );

        // Terjual + blok admin lengkap (punya PPN & total) → Completed
        $this->assertSame(
            StatusUnit::Completed,
            Unit::query()->where('kode_gb', 'GB-1234')->firstOrFail()->status
        );

        // Terjual via RS tapi tanpa No.Invoice/PPN → masuk antrean admin
        $this->assertSame(
            StatusUnit::MenungguAdmin,
            Unit::query()->where('kode_gb', 'GB-3212')->firstOrFail()->status
        );
    }

    public function test_status_pembayaran_ikut_excel(): void
    {
        $this->impor();

        $this->assertSame(
            StatusPembayaran::SudahTransfer,
            Unit::query()->where('kode_gb', 'GB-1234')->firstOrFail()->status_pembayaran
        );

        $this->assertSame(
            StatusPembayaran::BelumTransfer,
            Unit::query()->where('kode_gb', 'GB-986')->firstOrFail()->status_pembayaran
        );

        $this->assertNull(
            Unit::query()->where('kode_gb', 'GB-3206')->firstOrFail()->status_pembayaran,
            'Unit yang belum terjual tidak boleh punya status pembayaran'
        );
    }

    public function test_gudang_dan_marketing_terpetakan_ke_master(): void
    {
        $this->impor();

        $unit = Unit::query()->where('kode_gb', 'GB-3213')->firstOrFail();

        $this->assertSame('jogja', $unit->gudang?->nama);
        $this->assertSame('taryam', $unit->marketing?->nama);
        $this->assertSame('Tengah', $unit->tim);

        // Teks asli Excel "jogja,taryam" tetap tersimpan sebagai keterangan lokasi
        $this->assertSame('jogja,taryam', $unit->lokasi_detail);
    }

    public function test_setiap_unit_punya_mutasi_masuk(): void
    {
        $this->impor();

        foreach (Unit::query()->with('mutasi')->get() as $unit) {
            $this->assertTrue(
                $unit->mutasi->isNotEmpty(),
                "{$unit->kode_gb} tidak punya catatan mutasi"
            );
        }
    }

    public function test_tanggal_masuk_boleh_kosong(): void
    {
        $this->impor();

        $this->assertNull(
            Unit::query()->where('kode_gb', 'GB-986')->firstOrFail()->tanggal_masuk,
            'Excel tidak mengisi Tanggal Masuk untuk baris ini — jangan dikarang'
        );

        $this->assertNotNull(
            Unit::query()->where('kode_gb', 'GB-1234')->firstOrFail()->tanggal_masuk
        );
    }

    public function test_undo_menghapus_seluruh_hasil_impor(): void
    {
        $this->impor();

        $this->artisan('aset:import-excel --undo')->assertSuccessful();

        $this->assertSame(0, Unit::withTrashed()->count());
        $this->assertSame(0, \App\Models\StockMovement::query()->count());
    }

    public function test_impor_ulang_setelah_undo_tetap_13_unit(): void
    {
        $this->impor();
        $this->artisan('aset:import-excel --undo')->assertSuccessful();
        $this->impor();

        $this->assertSame(13, Unit::query()->count());
    }
}
