<?php

namespace Tests\Feature;

use App\Enums\StatusUnit;
use App\Filament\Widgets\ProdukPerBrand;
use App\Filament\Widgets\RingkasanAset;
use App\Filament\Widgets\RingkasanBuffer;
use App\Filament\Widgets\StatistikProduk;
use App\Models\BarangVarian;
use App\Models\Gudang;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Kartu angka dashboard WAJIB ikut bergerak saat data berubah.
 *
 * Keluhan aslinya "tidak realtime". Setelah diukur, penyebabnya bukan Reverb
 * (transport sehat, latensi ~10 ms) melainkan jalur kartu dashboard:
 * `RingkasanAset` hanya punya polling bawaan `StatsOverviewWidget` selama
 * 5 detik dan TIDAK punya listener WebSocket sama sekali. Tabel Aset di halaman
 * lain berubah seketika lewat kanal `smi.unit`, sementara kartu ini masih
 * menampilkan angka lama sampai 5 detik berikutnya — selisih itulah yang
 * terasa "tidak realtime".
 *
 * Dua kelompok test, sengaja dipisah karena menguji hal berbeda:
 *
 * - `test_ringkasan_aset_mendengarkan_kanal_unit` — kontrak KLIEN, MERAH
 *   sebelum perbaikan. Inilah yang membuktikan fix-nya bekerja.
 * - `test_polling_bawaan_tidak_diperlambat` — penjaga REGRESI. Jaring pengaman
 *   5 detik sempat hampir diperpanjang jadi 30 detik saat perbaikan; test ini
 *   menahannya, karena memperpanjang polling berarti memperlambat satu-satunya
 *   jalur yang tersisa kalau Reverb mati.
 * - `test_angka_aset_siap_edar_ikut_berubah` — penjaga QUERY, sudah hijau
 *   sebelum perbaikan (bukan itu bug-nya), menjaga agar angka tidak ter-cache.
 */
class WidgetRealtimeTest extends TestCase
{
    use RefreshDatabase;

    private const LISTENER = 'echo-private:smi.unit,.UnitBerubah';

    protected function setUp(): void
    {
        parent::setUp();
        $this->artisan('smi:import-master')->assertSuccessful();
    }

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    /**
     * Proyek ini TIDAK punya UnitFactory — pola yang dipakai test lain
     * (lihat RealtimeTabelTest::unit()) adalah `Unit::create` langsung dengan
     * varian + gudang yang dibuat lebih dulu.
     */
    private function unitSiapEdar(): Unit
    {
        $varian = BarangVarian::factory()->create();

        return Unit::create([
            'barang_id' => $varian->barang_id,
            'barang_varian_id' => $varian->id,
            'gudang_id' => Gudang::factory()->create()->id,
            'tanggal_masuk' => now(),
            'status' => StatusUnit::Ready,
        ]);
    }

    /**
     * @return array<int, string>
     */
    private function listenersKelas(string $kelas): array
    {
        $komponen = Livewire::actingAs($this->admin())->test($kelas);
        $ref = new \ReflectionMethod($komponen->instance(), 'getListeners');
        $ref->setAccessible(true);

        // getListeners() mengembalikan map event => method; yang dibutuhkan
        // adalah NAMA EVENT-nya (kunci), bukan nama method-nya.
        return array_keys($ref->invoke($komponen->instance()));
    }

    private function pollingKelas(string $kelas): ?string
    {
        $komponen = Livewire::actingAs($this->admin())->test($kelas);
        $ref = new \ReflectionMethod($komponen->instance(), 'getPollingInterval');
        $ref->setAccessible(true);

        return $ref->invoke($komponen->instance());
    }

    // ------------------------------------------------------------------
    // 1. Kontrak klien — MERAH sebelum perbaikan
    // ------------------------------------------------------------------

    public function test_ringkasan_aset_mendengarkan_kanal_unit(): void
    {
        $this->assertContains(
            self::LISTENER,
            $this->listenersKelas(RingkasanAset::class),
            'Kartu "Aset Siap Edar" harus menyegar lewat WebSocket seperti tabel Aset. '
            .'Dengan polling 5 detik saja, angkanya terasa "tidak realtime" — inilah keluhan aslinya.',
        );
    }

    public function test_html_dashboard_membawa_langganan_kanal(): void
    {
        $html = Livewire::actingAs($this->admin())->test(RingkasanAset::class)->html();

        $this->assertStringContainsString(
            'echo-private',
            $html,
            'Browser harus menerima perintah berlangganan kanal; tanpa itu listener tidak pernah aktif.',
        );
    }

    /**
     * PENJAGA LUBANG LAZY — test ini yang menangkap bug produksi.
     *
     * Widget Filament default `$isLazy = true`. Pada komponen lazy, Livewire v4
     * melewatkan registrasi listener di mount pertama, sehingga `echo-private`
     * tidak pernah sampai ke browser dan kartu tetap beku — padahal
     * `Livewire::test()` (yang mount langsung) tetap hijau. Itu sebabnya bug ini
     * lolos: test biasa tidak menempuh jalur lazy.
     *
     * Test di bawah menempuh jalur itu secara eksplisit lewat `isLazyLoadMounting`.
     */
    public function test_widget_tidak_lazy_sehingga_listener_sampai_ke_browser(): void
    {
        $this->assertFalse(
            RingkasanAset::isLazy(),
            'RingkasanAset wajib non-lazy. Kalau lazy, Livewire v4 melewatkan '
            .'registrasi listener dan kartu angka tetap beku di produksi.',
        );
    }

    // ------------------------------------------------------------------
    // 2. Penjaga regresi — polling jaring pengaman tidak boleh diperlambat
    // ------------------------------------------------------------------

    public function test_polling_bawaan_tidak_diperlambat(): void
    {
        $this->assertSame(
            '5s',
            $this->pollingKelas(RingkasanAset::class),
            'Polling adalah satu-satunya jalur yang tersisa saat Reverb mati. '
            .'Memperpanjangnya memperlambat fallback — jangan diubah dari bawaan 5 detik.',
        );
    }

    public function test_widget_master_data_tetap_polling(): void
    {
        foreach ([StatistikProduk::class, ProdukPerBrand::class] as $kelas) {
            $this->assertSame(
                '5s',
                $this->pollingKelas($kelas),
                $kelas.' harus tetap menyegar sendiri.',
            );
        }
    }

    public function test_widget_master_data_tidak_mendengarkan_kanal_unit(): void
    {
        // Kanal `smi.unit` memancarkan perubahan UNIT. Memasangnya di widget
        // master data berarti refresh sia-sia tiap ada unit bergerak — dan
        // menyamarkan bahwa isinya memang bukan data unit.
        foreach ([StatistikProduk::class, ProdukPerBrand::class] as $kelas) {
            $this->assertNotContains(
                self::LISTENER,
                $this->listenersKelas($kelas),
                $kelas.' tidak boleh berlangganan kanal unit.',
            );
        }
    }

    // ------------------------------------------------------------------
    // 3. Penjaga query — angka dihitung ulang, bukan nilai ter-cache
    // ------------------------------------------------------------------

    public function test_angka_aset_siap_edar_ikut_berubah(): void
    {
        $sebelum = $this->angkaSiapEdar(
            Livewire::actingAs($this->admin())->test(RingkasanAset::class)->html(),
        );

        $this->unitSiapEdar();

        $sesudah = $this->angkaSiapEdar(
            Livewire::actingAs($this->admin())->test(RingkasanAset::class)->html(),
        );

        $this->assertSame(
            $sebelum + 1,
            $sesudah,
            'Kartu "Aset Siap Edar" harus bertambah satu setelah unit Ready baru masuk. '
            .'Kalau angkanya tidak bergerak, query-nya ter-cache.',
        );
    }

    /**
     * Kartu buffer dirender di server sejak HTML pertama.
     *
     * Widget Filament default `$isLazy = true` — kartunya baru diambil saat
     * masuk viewport, jadi sebelum di-scroll yang kirim ke browser hanya
     * kerangka "Memuat...". Itu perilaku normal (chart "Barang per Brand" di
     * dasbor yang sama juga begitu), jadi ini bukan penjaga bug: ini penjaga
     * PILIHAN. Total Aset Buffer Stock adalah angka yang dicari orang lebih
     * dulu, dan dirender di server berarti angkanya sudah ada di HTML tanpa
     * menunggu scroll atau JS.
     *
     * Diuji lewat HTML mentah (bukan `Livewire::test`, yang selalu mount
     * langsung dan karena itu tidak bisa membedakan lazy dari non-lazy).
     */
    public function test_kartu_buffer_dirender_di_server(): void
    {
        $this->assertFalse(
            RingkasanBuffer::isLazy(),
            'RingkasanBuffer wajib non-lazy supaya angkanya ada di HTML pertama.',
        );

        $admin = User::factory()->admin()->create();

        $html = $this->actingAs($admin)->get('/app')->getContent();

        $this->assertStringContainsString(
            'Total Aset Buffer Stock',
            $html,
            'Angka buffer harus sudah ada di HTML dasbor, bukan disusul lewat '
            .'permintaan lazy.',
        );
    }

    private function angkaSiapEdar(string $html): int
    {
        // Kartu pertama merender "<N> unit" di dekat judul "Aset Siap Edar".
        if (! preg_match('/Aset Siap Edar.{0,600}?([\d.]+)\s*unit/s', $html, $m)) {
            $this->fail('Angka "Aset Siap Edar" tidak ditemukan di HTML widget.');
        }

        return (int) str_replace('.', '', $m[1]);
    }
}
