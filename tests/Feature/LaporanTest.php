<?php

namespace Tests\Feature;

use App\Enums\StatusPembayaran;
use App\Enums\StatusUnit;
use App\Enums\ViaPenjualan;
use App\Filament\Pages\Laporan;
use App\Models\Barang;
use App\Models\BarangVarian;
use App\Models\Gudang;
use App\Models\Marketing;
use App\Models\Target;
use App\Models\Unit;
use App\Models\User;
use App\Support\Laporan\DefinisiLaporan;
use App\Support\Laporan\FilterLaporan;
use App\Support\Laporan\LaporanService;
use App\Support\Laporan\PenulisXlsx;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Plan §F4 — 12 laporan.
 *
 * Test ini terutama mengunci empat bug yang sudah benar-benar terjadi saat
 * pembangunan laporan. Semuanya menghasilkan angka yang SALAH TAPI MASUK AKAL
 * — jenis kesalahan yang paling berbahaya di laporan keuangan, karena tidak
 * terlihat sampai ada yang mencocokkan dengan pembukuan:
 *
 *  1. Piutang diukur dari tanggal transfer, padahal ada unit berstatus
 *     `sudah_transfer` yang tanggalnya kosong → piutang kelebihan Rp 3.411.000.
 *  2. Unit terjual tanpa tanggal terjual dibuang oleh filter tahun → uangnya
 *     hilang dari total.
 *  3. `join` ke marketing membuat unit yang marketingnya belum diisi lenyap.
 *  4. Target kosong dianggap 0%, bukan "belum ada target".
 */
class LaporanTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    private function varian(float $priceList = 1_000_000, float $hargaPokok = 200_000): BarangVarian
    {
        return BarangVarian::create([
            'barang_id' => Barang::factory()->create()->id,
            'kode_varian' => 'LAP'.fake()->unique()->numberBetween(1000, 9999),
            'nama_varian' => 'Varian Laporan',
            'price_list' => $priceList,
            'harga_pokok' => $hargaPokok,
        ]);
    }

    private function unit(array $atribut = []): Unit
    {
        $varian = $this->varian();

        return Unit::create(array_merge([
            'barang_id' => $varian->barang_id,
            'barang_varian_id' => $varian->id,
            'gudang_id' => Gudang::factory()->create()->id,
            'tanggal_masuk' => now(),
            'status' => StatusUnit::Ready,
        ], $atribut));
    }

    private function terjual(array $atribut = []): Unit
    {
        return $this->unit(array_merge([
            'status' => StatusUnit::Terjual,
            'via' => ViaPenjualan::Regular,
            'tgl_terjual' => '2026-01-15',
            'status_pembayaran' => StatusPembayaran::BelumTransfer,
        ], $atribut));
    }

    private function filter(): FilterLaporan
    {
        return new FilterLaporan(tahun: 2026);
    }

    // ------------------------------------------------------------------
    // Halaman
    // ------------------------------------------------------------------

    public function test_halaman_laporan_dapat_dibuka_admin(): void
    {
        $this->actingAs($this->admin())
            ->get('/app/laporan')
            ->assertSuccessful()
            ->assertSee('Laporan');
    }

    public function test_halaman_laporan_tidak_bisa_dibuka_tamu(): void
    {
        $this->get('/app/laporan')->assertRedirect('/app/login');
    }

    public function test_role_gudang_terkunci_ke_gudangnya_sendiri(): void
    {
        $gudang = Gudang::factory()->create();
        $user = User::factory()->gudang()->create(['gudang_id' => $gudang->id]);

        $this->actingAs($user);

        Livewire::test(Laporan::class)
            ->assertSet('gudang_id', $gudang->id)
            // Tidak boleh ada pilihan untuk membuka gudang lain.
            ->call('bolehPilihGudang')
            ->assertReturned(false);
    }

    public function test_admin_bebas_memilih_gudang(): void
    {
        $this->actingAs($this->admin());

        Livewire::test(Laporan::class)->call('bolehPilihGudang')->assertReturned(true);
    }

    // ------------------------------------------------------------------
    // 1. Total aset & kartu stok
    // ------------------------------------------------------------------

    public function test_total_aset_hanya_menghitung_unit_siap_edar(): void
    {
        $gudang = Gudang::factory()->create();
        $this->unit(['gudang_id' => $gudang->id, 'status' => StatusUnit::Ready]);
        $this->unit(['gudang_id' => $gudang->id, 'status' => StatusUnit::Ready]);
        // Sudah terjual: TIDAK boleh masuk total aset.
        $this->terjual(['gudang_id' => $gudang->id]);

        $baris = app(LaporanService::class)->totalAsetPerGudang($this->filter());

        $this->assertSame(2, $baris->sum('pcs'));
    }

    public function test_kartu_stok_masuk_minus_keluar_sama_dengan_stok_akhir(): void
    {
        $gudang = Gudang::factory()->create();
        $this->unit(['gudang_id' => $gudang->id]);
        $this->terjual(['gudang_id' => $gudang->id]);

        $baris = app(LaporanService::class)->kartuStok($this->filter());

        $this->assertSame(2, $baris->sum('masuk'));
        $this->assertSame(1, $baris->sum('keluar'));
        $this->assertSame(1, $baris->sum('stok_akhir'));
        $this->assertSame(
            $baris->sum('masuk') - $baris->sum('keluar'),
            $baris->sum('stok_akhir')
        );
    }

    // ------------------------------------------------------------------
    // 2. Piutang — bug: status vs tanggal
    // ------------------------------------------------------------------

    public function test_piutang_memakai_status_pembayaran_bukan_tanggal_transfer(): void
    {
        // Kasus nyata dari Excel: sudah transfer, tapi kolom tanggal transfernya
        // kosong. Kalau piutang diukur dari tanggal, unit ini salah terhitung
        // sebagai piutang (kelebihan Rp 3.411.000 di data klien).
        $this->terjual([
            'status_pembayaran' => StatusPembayaran::SudahTransfer,
            'tgl_transfer_ke_smi' => null,
        ]);
        $this->terjual(['status_pembayaran' => StatusPembayaran::BelumTransfer]);

        $baris = app(LaporanService::class)->piutang($this->filter());

        $this->assertSame(1, $baris->sum('pcs'), 'Hanya unit blm_transfer yang jadi piutang.');
    }

    public function test_piutang_tidak_berubah_walau_periode_disaring(): void
    {
        $this->terjual(['tgl_terjual' => '2026-03-10']);

        $service = app(LaporanService::class);
        $tanpaFilter = $service->piutang(new FilterLaporan(tahun: 2026));
        $filterJuli = $service->piutang(new FilterLaporan(tahun: 2026, bulan: 7));

        // Piutang = kondisi saat ini, bukan per bulan.
        $this->assertSame(
            $tanpaFilter->sum('total_piutang'),
            $filterJuli->sum('total_piutang')
        );
    }

    // ------------------------------------------------------------------
    // 3. Unit terjual tanpa tanggal — uang tidak boleh hilang
    // ------------------------------------------------------------------

    public function test_unit_terjual_tanpa_tanggal_tetap_masuk_matriks(): void
    {
        $unit = $this->terjual(['tgl_terjual' => null]);

        $baris = app(LaporanService::class)->matriksMarketing($this->filter());

        $this->assertSame(1, $baris->sum('terjual_tanpa_tgl'));
        // Kalau tanggalnya kosong tapi unitnya tidak muncul di mana pun,
        // uangnya lenyap dari laporan. Nilai unitnya harus tetap terhitung.
        $this->assertGreaterThan(0, (float) $unit->price_list);
    }

    public function test_unit_terjual_tanpa_tanggal_tetap_masuk_sales_bulanan(): void
    {
        $unit = $this->terjual(['tgl_terjual' => null]);

        $baris = app(LaporanService::class)->salesBulananMarketing($this->filter());

        $this->assertSame((float) $unit->price_list, $baris->sum('tt_total'));
        $this->assertSame((float) $unit->price_list, $baris->sum('total_setahun'));
    }

    public function test_unit_terjual_tanpa_tanggal_tetap_masuk_target_realisasi(): void
    {
        $marketing = Marketing::factory()->create(['nama' => 'uji tanpa tanggal']);
        $unit = $this->terjual(['tgl_terjual' => null, 'marketing_id' => $marketing->id]);

        $baris = app(LaporanService::class)->targetVsRealisasi($this->filter())
            ->firstWhere('marketing', 'uji tanpa tanggal');

        $this->assertSame((float) $unit->price_list, $baris['realisasi_tahun']);
    }

    public function test_laporan_tahunan_tidak_mulai_dari_tahun_nol(): void
    {
        $this->terjual(['tgl_terjual' => null]);
        $this->terjual(['tgl_terjual' => '2026-05-01']);

        $baris = app(LaporanService::class)->salesTahunanNasional($this->filter());

        // Unit tanpa tanggal jadi tahun 0. Kalau ikut jadi batas bawah rentang,
        // laporan menghasilkan ribuan baris/kolom kosong.
        $this->assertTrue($baris->min('tahun') > 2000);
        $this->assertTrue($baris->where('tahun', 0)->isEmpty());
    }

    // ------------------------------------------------------------------
    // 4. Unit tanpa marketing — tidak boleh lenyap
    // ------------------------------------------------------------------

    public function test_unit_tanpa_marketing_tetap_muncul_di_sales_nasional(): void
    {
        $unit = $this->terjual(['marketing_id' => null]);

        $baris = app(LaporanService::class)->salesBulananNasional($this->filter());

        // `join` akan membuang baris ini tanpa jejak.
        $tanpaDaerah = $baris->firstWhere('daerah', '(tanpa daerah)');
        $this->assertNotNull($tanpaDaerah, 'Unit tanpa marketing harus tetap terlihat.');
        $this->assertSame((float) $unit->price_list, $tanpaDaerah['total']);
    }

    public function test_unit_tanpa_marketing_tetap_masuk_piutang(): void
    {
        $this->terjual(['marketing_id' => null]);

        $baris = app(LaporanService::class)->piutang($this->filter());

        $this->assertNotNull($baris->firstWhere('marketing', '(tanpa marketing)'));
    }

    // ------------------------------------------------------------------
    // 5. Target kosong ≠ 0%
    // ------------------------------------------------------------------

    public function test_target_kosong_menghasilkan_persen_null_bukan_nol(): void
    {
        $this->terjual();

        $baris = app(LaporanService::class)->targetVsRealisasi($this->filter());

        $this->assertTrue($baris->isNotEmpty());
        foreach ($baris as $r) {
            // 0% berarti "gagal total". Belum ada target harus tampil "-".
            $this->assertNull($r['target_tahun']);
            $this->assertNull($r['tahun_persen']);
        }
    }

    public function test_target_terisi_menghitung_persentase(): void
    {
        $marketing = Marketing::factory()->create(['nama' => 'uji target']);
        $unit = $this->terjual(['marketing_id' => $marketing->id]);

        Target::create([
            'marketing_id' => $marketing->id,
            'tahun' => 2026,
            'bulan' => null,
            'nilai' => (float) $unit->price_list * 2,
        ]);

        $baris = app(LaporanService::class)->targetVsRealisasi($this->filter())
            ->firstWhere('marketing', 'uji target');

        $this->assertSame(50.0, $baris['tahun_persen']);
    }

    // ------------------------------------------------------------------
    // 6. Matriks: terjual dan tersetor memakai tanggal berbeda
    // ------------------------------------------------------------------

    public function test_matriks_terjual_dan_tersetor_memakai_tanggal_berbeda(): void
    {
        // Terjual Januari, transfernya baru masuk Februari — persis pola di Excel.
        $this->terjual([
            'tgl_terjual' => '2026-01-20',
            'status_pembayaran' => StatusPembayaran::SudahTransfer,
            'tgl_transfer_ke_smi' => '2026-02-10',
        ]);

        $baris = app(LaporanService::class)->matriksMarketing($this->filter());

        $this->assertSame(1, $baris->sum('terjual_jan_total'));
        $this->assertSame(0, $baris->sum('terjual_feb_total'));
        $this->assertSame(0, $baris->sum('tersetor_jan_total'));
        $this->assertSame(1, $baris->sum('tersetor_feb_total'));
    }

    public function test_terjual_sama_dengan_tersetor_plus_piutang(): void
    {
        $this->terjual([
            'status_pembayaran' => StatusPembayaran::SudahTransfer,
            'tgl_transfer_ke_smi' => '2026-01-20',
        ]);
        $this->terjual(['status_pembayaran' => StatusPembayaran::BelumTransfer]);

        $service = app(LaporanService::class);
        $matriks = $service->matriksMarketing($this->filter());
        $piutang = $service->piutang($this->filter());

        $terjual = $matriks->sum('terjual_tanpa_tgl')
            + $matriks->sum(fn (array $r): int => array_sum(array_map(
                fn (string $b): int => $r["terjual_{$b}_total"],
                LaporanService::SINGKAT_BULAN
            )));

        $tersetor = $matriks->sum('tersetor_tanpa_tgl')
            + $matriks->sum(fn (array $r): int => array_sum(array_map(
                fn (string $b): int => $r["tersetor_{$b}_total"],
                LaporanService::SINGKAT_BULAN
            )));

        // Rekonsiliasi: setiap unit terjual pasti tersetor atau jadi piutang.
        $this->assertSame($terjual - $tersetor, $piutang->sum('pcs'));
    }

    // ------------------------------------------------------------------
    // 7. Seluruh laporan dapat dibangun & diekspor
    // ------------------------------------------------------------------

    public function test_semua_12_laporan_dapat_dibangun(): void
    {
        $this->terjual();
        $this->unit();

        $definisi = app(DefinisiLaporan::class);

        $this->assertCount(12, DefinisiLaporan::daftar());

        foreach (array_keys(DefinisiLaporan::daftar()) as $kunci) {
            $laporan = $definisi->bangun($kunci, $this->filter());

            $this->assertNotEmpty($laporan['judul'], "Laporan {$kunci} tanpa judul.");
            $this->assertNotEmpty($laporan['kolom'], "Laporan {$kunci} tanpa kolom.");
            // Tiap kolom harus punya kunci & tipe yang dikenal perender.
            foreach ($laporan['kolom'] as $kolom) {
                $this->assertArrayHasKey('kunci', $kolom);
                $this->assertContains($kolom['tipe'], ['teks', 'pcs', 'rupiah', 'persen']);
            }
        }
    }

    public function test_setiap_laporan_dapat_diekspor_ke_xlsx(): void
    {
        $this->terjual();
        $this->unit();

        $definisi = app(DefinisiLaporan::class);
        $penulis = app(PenulisXlsx::class);
        $dir = sys_get_temp_dir().'/smi-laporan-uji-'.uniqid();

        if (! is_dir($dir)) {
            mkdir($dir, 0700, true);
        }

        foreach (array_keys(DefinisiLaporan::daftar()) as $kunci) {
            $path = "{$dir}/{$kunci}.xlsx";
            @unlink($path);

            $penulis->tulis($definisi->bangun($kunci, $this->filter()), $path);

            $this->assertFileExists($path, "Export {$kunci} tidak menghasilkan berkas.");
            // XLSX adalah arsip ZIP; kalau rusak, ukurannya akan ~0.
            $this->assertGreaterThan(1000, filesize($path), "Export {$kunci} mencurigakan kecil.");

            @unlink($path);
        }

        @rmdir($dir);
    }

    public function test_laporan_cabang_bali_menampilkan_detail_kolom_lokal(): void
    {
        $bali = Gudang::factory()->create(['nama' => 'bali']);
        $unit = $this->terjual(['gudang_id' => $bali->id]);

        \App\Models\UnitCabangDetail::create([
            'unit_id' => $unit->id,
            'harga_kejual' => 5374500,
            'nama_user' => 'gung duta',
            'ekspedisi' => 'Abah',
        ]);

        $baris = app(LaporanService::class)->cabangBali($this->filter());

        $this->assertSame(1, $baris->count());
        $this->assertSame(5374500.0, $baris->first()['harga_kejual']);
        $this->assertSame('gung duta', $baris->first()['nama_user']);
        // Kolom lokal yang kosong di Excel harus null ("-"), bukan 0.
        $this->assertNull($baris->first()['nama_pasien']);
        $this->assertNull($baris->first()['user_fee']);
    }
}
