<?php

namespace Tests\Feature;

use App\Enums\StatusPembayaran;
use App\Enums\StatusUnit;
use App\Enums\ViaPenjualan;
use App\Models\Barang;
use App\Models\BarangVarian;
use App\Models\Gudang;
use App\Models\Setting;
use App\Models\Unit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

/**
 * Plan §F5 — hardening rumus uang.
 *
 * Berkas ini mengunci rumus dari SISI YANG BERBEDA dari LedgerAsetTest.
 * LedgerAsetTest memeriksa satu rumus satu per satu dengan angka yang rapi;
 * di sini yang diuji adalah sifat yang harus tetap benar untuk SEMUA
 * kombinasi: tiga jalur × toggle tim/leader × tarif yang diubah admin.
 *
 * Alasannya konkret: tarif di halaman Pengaturan bisa diubah kapan saja tanpa
 * deploy. Kalau ada satu jalur yang lupa membaca Setting dan memakai angka
 * mati 11%, kesalahannya baru ketahuan setelah laporan keuangan dicocokkan
 * dengan pembukuan — berbulan-bulan kemudian.
 *
 * CATATAN PENTING soal harga: `price_list` dan `setor_smi` TIDAK diisi manual
 * di test ini. Unit::booted() memanggil ambilSnapshotHarga() yang menimpanya
 * dari master varian. Jadi angka uji diambil dari varian yang dibuat khusus —
 * mengisi price_list langsung di sini akan diam-diam tertimpa dan test-nya
 * lulus dengan angka yang salah.
 */
class HardeningRumusTest extends TestCase
{
    use RefreshDatabase;

    private function varian(float $priceList = 1_000_000, float $hargaPokok = 200_000): BarangVarian
    {
        $barang = Barang::factory()->create();

        return BarangVarian::create([
            'barang_id' => $barang->id,
            'kode_varian' => 'HRD'.fake()->unique()->numberBetween(1000, 9999),
            'nama_varian' => 'Varian Hardening',
            'price_list' => $priceList,
            'harga_pokok' => $hargaPokok,
        ]);
    }

    /**
     * Unit dengan varian ber-harga tertentu.
     *
     * setor_smi & profit_smi ikut dihitung dari price_list varian (default
     * tarif setor 40%), jadi tidak diisi manual.
     */
    private function unit(float $priceList, array $atribut = []): Unit
    {
        $varian = $this->varian($priceList);

        return Unit::create(array_merge([
            'barang_id' => $varian->barang_id,
            'barang_varian_id' => $varian->id,
            'gudang_id' => Gudang::factory()->create()->id,
            'tanggal_masuk' => now(),
            'status' => StatusUnit::Ready,
        ], $atribut));
    }

    private function ubahTarif(string $key, string $nilai): void
    {
        Setting::query()->updateOrCreate(['key' => $key], ['value' => $nilai]);
        Cache::flush();
    }

    // ------------------------------------------------------------------
    // Jalur 1: Regular
    // ------------------------------------------------------------------

    public function test_regular_tanpa_tim_leader_tidak_menambahkan_bonus(): void
    {
        // PL 1.000.000 → setor 600.000 (40%), PPN 11% = 110.000.
        $unit = $this->unit(1_000_000, [
            'via' => ViaPenjualan::Regular,
            'dengan_tim_leader' => false,
        ]);

        $this->assertSame('600000.00', (string) $unit->setor_smi);
        $this->assertSame('110000.00', (string) $unit->nilai_ppn_11_reg);
        $this->assertSame('710000.00', (string) $unit->total_ditransfer_reg);
    }

    public function test_regular_dengan_tim_leader_menambahkan_10_persen(): void
    {
        $unit = $this->unit(1_000_000, [
            'via' => ViaPenjualan::Regular,
            'dengan_tim_leader' => true,
        ]);

        // 600.000 + 110.000 PPN + 100.000 bonus tim = 810.000.
        $this->assertSame('100000.00', (string) $unit->tim_leader_reg);
        $this->assertSame('810000.00', (string) $unit->total_ditransfer_reg);
    }

    public function test_bonus_tim_hanya_masuk_total_bila_toggle_menyala(): void
    {
        // Kasus yang paling mudah salah: kolom tim_leader_reg tetap terisi
        // walau toggle-nya mati, lalu ikut terjumlah di total transfer.
        $mati = $this->unit(2_000_000, [
            'via' => ViaPenjualan::Regular,
            'dengan_tim_leader' => false,
        ]);
        $nyala = $this->unit(2_000_000, [
            'via' => ViaPenjualan::Regular,
            'dengan_tim_leader' => true,
        ]);

        // PL 2.000.000 → setor 1.200.000, PPN 220.000, bonus 200.000.
        $this->assertSame('1200000.00', (string) $mati->setor_smi);

        // Kolom bonus terisi di kedua kasus (informatif, sesuai Excel), tetapi
        // hanya yang toggle-nya menyala yang masuk ke total transfer.
        $this->assertSame('200000.00', (string) $mati->tim_leader_reg);
        $this->assertSame('200000.00', (string) $nyala->tim_leader_reg);

        $this->assertSame('1420000.00', (string) $mati->total_ditransfer_reg);
        $this->assertSame('1620000.00', (string) $nyala->total_ditransfer_reg);
    }

    // ------------------------------------------------------------------
    // Jalur 2: Rumah Sakit — dua mode PPN
    // ------------------------------------------------------------------

    public function test_rs_mode_otomatis_memakai_nilai_invoice_bukan_price_list(): void
    {
        // Rumah sakit menagih lewat invoice, bukan price list. Kalau salah
        // sumber, angkanya tetap "masuk akal" — karena itu diuji eksplisit.
        $unit = $this->unit(1_000_000, [
            'via' => ViaPenjualan::RS,
            'dengan_tim_leader' => false,
            'nilai_invoice' => 2_000_000,
            'ppn_rs_manual' => false,
        ]);

        // 11% dari 2.000.000 = 220.000 — BUKAN 110.000 dari price list.
        $this->assertSame('220000.00', (string) $unit->nilai_ppn_11_rs);
        $this->assertSame('820000.00', (string) $unit->total_ditransfer_rs);
    }

    public function test_rs_mode_manual_tidak_ditimpa_walau_invoice_diubah(): void
    {
        $unit = $this->unit(1_000_000, [
            'via' => ViaPenjualan::RS,
            'dengan_tim_leader' => false,
            'nilai_invoice' => 2_000_000,
            'ppn_rs_manual' => true,
            'nilai_ppn_11_rs' => 175_000,
        ]);

        $this->assertSame('175000.00', (string) $unit->nilai_ppn_11_rs);
        $this->assertSame('775000.00', (string) $unit->total_ditransfer_rs);

        // Ubah invoice — angka manual harus bertahan.
        $unit->nilai_invoice = 9_000_000;
        $unit->save();

        $this->assertSame('175000.00', (string) $unit->refresh()->nilai_ppn_11_rs);
    }

    public function test_rs_dengan_tim_leader_memakai_price_list_untuk_bonus(): void
    {
        // Bonus tim/leader selalu dari price list, sedangkan PPN dari invoice.
        // Dua sumber berbeda dalam satu jalur — sumber kekeliruan yang nyata.
        $unit = $this->unit(1_000_000, [
            'via' => ViaPenjualan::RS,
            'dengan_tim_leader' => true,
            'nilai_invoice' => 2_000_000,
            'ppn_rs_manual' => false,
        ]);

        $this->assertSame('100000.00', (string) $unit->tim_leader_rs);
        // 600.000 + 220.000 + 100.000
        $this->assertSame('920000.00', (string) $unit->total_ditransfer_rs);
    }

    // ------------------------------------------------------------------
    // Jalur 3: Donasi
    // ------------------------------------------------------------------

    public function test_donasi_tidak_masuk_total_transfer(): void
    {
        $unit = $this->unit(1_000_000, [
            'via' => ViaPenjualan::Donasi,
            'ke_dokter_siapa' => 'RS Umum',
            'harga_yang_dibayar' => 250_000,
        ]);

        // Donasi bukan penjualan: totalTransfer() harus 0 walau blok Reg/RS
        // di baris ini berisi angka (lihat test berikutnya).
        $this->assertSame(0.0, $unit->totalTransfer());
    }

    /**
     * TEMUAN — perlu keputusan klien sebelum diubah.
     *
     * hitungBlokRegular() dipanggil tanpa memandang `via`, jadi unit DONASI
     * tetap mendapat nilai_ppn_11_reg = 11% × price list dan
     * total_ditransfer_reg terisi penuh. Hal yang sama terjadi pada unit
     * REGULAR yang kolom RS-nya ikut terisi, dan sebaliknya.
     *
     * Perilaku blok silang ini BUKAN kecelakaan: nilai itu memang ada di Excel
     * klien (lihat ImportAsetExcelTest — GB-1234 jalur Regular tetapi
     * total_ditransfer_rs terisi 2.837.700). Karena itu test ini mengunci
     * keadaan SEKARANG, bukan perilaku yang kita inginkan.
     *
     * Dampaknya ada di laporan: `adminSalesBulanan()` menjumlahkan kolom
     * reg_ppn/reg_total_transfer untuk SEMUA unit, termasuk unit berjalur RS
     * dan Donasi. Perbaikannya (filter per jalur, atau kosongkan blok yang
     * tidak relevan) mengubah angka yang dilihat klien — jadi harus
     * dikonfirmasi dulu, bukan diputuskan sendiri.
     */
    public function test_blok_silang_terisi_mengikuti_excel_klien(): void
    {
        $donasi = $this->unit(1_000_000, [
            'via' => ViaPenjualan::Donasi,
            'ke_dokter_siapa' => 'RS Umum',
            'harga_yang_dibayar' => 250_000,
        ]);

        // Keadaan sekarang: blok Regular ikut terisi pada unit Donasi.
        $this->assertSame('110000.00', (string) $donasi->nilai_ppn_11_reg);
        $this->assertSame('710000.00', (string) $donasi->total_ditransfer_reg);

        // Unit Regular juga mendapat blok RS terisi (0 karena invoice kosong).
        $regular = $this->unit(1_000_000, [
            'via' => ViaPenjualan::Regular,
            'nilai_invoice' => null,
        ]);

        $this->assertSame('0.00', (string) $regular->nilai_ppn_11_rs);
        $this->assertSame('600000.00', (string) $regular->total_ditransfer_rs);
    }

    public function test_donasi_lengkap_hanya_bila_dua_kolom_terisi(): void
    {
        $kurang = $this->unit(1_000_000, [
            'via' => ViaPenjualan::Donasi,
            'ke_dokter_siapa' => 'RS Umum',
            'harga_yang_dibayar' => null,
        ]);

        $this->assertFalse($kurang->blokAdminLengkap(), 'Tanpa nominal, donasi belum lengkap.');

        $lengkap = $this->unit(1_000_000, [
            'via' => ViaPenjualan::Donasi,
            'ke_dokter_siapa' => 'RS Umum',
            'harga_yang_dibayar' => 250_000,
        ]);

        $this->assertTrue($lengkap->blokAdminLengkap());
    }

    // ------------------------------------------------------------------
    // Tarif diubah admin — SEMUA jalur harus ikut, tanpa deploy
    // ------------------------------------------------------------------

    public function test_mengubah_tarif_ppn_menggeser_kedua_jalur(): void
    {
        $this->ubahTarif(Setting::PPN_PERSEN, '12');

        $reg = $this->unit(1_000_000, [
            'via' => ViaPenjualan::Regular,
        ]);

        $rs = $this->unit(1_000_000, [
            'via' => ViaPenjualan::RS,
            'nilai_invoice' => 1_000_000,
            'ppn_rs_manual' => false,
        ]);

        // 12% dari 1.000.000 = 120.000 di kedua jalur.
        $this->assertSame('120000.00', (string) $reg->nilai_ppn_11_reg);
        $this->assertSame('120000.00', (string) $rs->nilai_ppn_11_rs);
    }

    public function test_mengubah_tarif_tim_leader_menggeser_bonus(): void
    {
        $this->ubahTarif(Setting::PERSEN_TIM_LEADER, '15');

        $unit = $this->unit(1_000_000, [
            'via' => ViaPenjualan::Regular,
            'dengan_tim_leader' => true,
        ]);

        // PPN tetap 11% = 110.000; yang bergeser hanya bonusnya jadi 150.000.
        $this->assertSame('150000.00', (string) $unit->tim_leader_reg);
        $this->assertSame('860000.00', (string) $unit->total_ditransfer_reg);
    }

    public function test_mengubah_tarif_setor_menggeser_setor_semua_varian(): void
    {
        $this->ubahTarif(Setting::PERSEN_SETOR_SMI, '50');

        $varian = $this->varian(1_000_000, 200_000);

        // Setor SMI = 1.000.000 − 50% = 500.000; profit = 500.000 − 200.000.
        $this->assertSame('500000.00', (string) $varian->setor_smi);
        $this->assertSame('300000.00', (string) $varian->profit_smi);
    }

    public function test_menyimpan_ulang_tidak_menggandakan_angka(): void
    {
        // Bug klasik: nilai turunan dijumlahkan ke dirinya sendiri saat save
        // berulang. Tiga kali simpan harus menghasilkan angka yang sama.
        $unit = $this->unit(1_000_000, [
            'via' => ViaPenjualan::Regular,
            'dengan_tim_leader' => true,
        ]);

        $awal = (string) $unit->total_ditransfer_reg;

        $unit->save();
        $unit->save();
        $unit->refresh()->save();

        $this->assertSame($awal, (string) $unit->refresh()->total_ditransfer_reg);
    }

    public function test_ppn_dibulatkan_ke_rupiah_penuh(): void
    {
        // 333.333 × 11% = 36.666,63 → harus jadi 36.667, bukan desimal.
        $unit = $this->unit(333_333, [
            'via' => ViaPenjualan::Regular,
        ]);

        $this->assertSame('36667.00', (string) $unit->nilai_ppn_11_reg);
    }

    public function test_setor_dan_profit_varian_konsisten_dengan_tarif(): void
    {
        $varian = $this->varian(1_000_000, 200_000);

        // Setor SMI = 1.000.000 − 40% = 600.000; profit = 600.000 − 200.000.
        $this->assertSame('600000.00', (string) $varian->setor_smi);
        $this->assertSame('400000.00', (string) $varian->profit_smi);
    }

    // ------------------------------------------------------------------
    // Snapshot harga tidak boleh ikut berubah saat master diubah
    // ------------------------------------------------------------------

    public function test_ubah_tarif_tidak_mengubah_snapshot_unit_lama(): void
    {
        // Unit lama sudah terjual dengan tarif 11%. Setelah tarif naik jadi 12%,
        // laporan penjualan lama TIDAK boleh ikut berubah — itu sudah terjadi.
        $unit = $this->unit(1_000_000, [
            'via' => ViaPenjualan::Regular,
        ]);

        $this->assertSame('110000.00', (string) $unit->nilai_ppn_11_reg);

        $this->ubahTarif(Setting::PPN_PERSEN, '12');

        // Angka tersimpan tetap. Hanya dihitung ulang bila ada yang menyimpan.
        $this->assertSame('110000.00', (string) $unit->refresh()->nilai_ppn_11_reg);
    }

    public function test_ubah_harga_master_tidak_mengubah_unit_yang_sudah_ada(): void
    {
        $unit = $this->unit(1_000_000, ['via' => ViaPenjualan::Regular]);
        $varian = $unit->varian;

        $this->assertSame('1000000.00', (string) $unit->price_list);

        $varian->update(['price_list' => 5_000_000]);

        // Snapshot: unit lama tetap memakai harga saat dicatat.
        $this->assertSame('1000000.00', (string) $unit->refresh()->price_list);
    }

    // ------------------------------------------------------------------
    // Alur status: jangan sampai unit diam-diam dianggap selesai
    // ------------------------------------------------------------------

    public function test_unit_menunggu_admin_belum_dianggap_aset_maupun_selesai(): void
    {
        $unit = $this->unit(1_000_000, [
            'via' => ViaPenjualan::Regular,
            'status' => StatusUnit::MenungguAdmin,
            'status_pembayaran' => StatusPembayaran::BelumTransfer,
        ]);

        $this->assertFalse($unit->status->masihAset(), 'Sudah terjual — bukan aset gudang lagi.');
        $this->assertTrue($unit->status->perluTindakanAdmin());
        $this->assertNotSame(StatusUnit::Completed, $unit->status);
    }

    public function test_completed_menandai_transfer_terkonfirmasi(): void
    {
        $unit = $this->unit(1_000_000, [
            'via' => ViaPenjualan::Regular,
            'status' => StatusUnit::Completed,
            'status_pembayaran' => StatusPembayaran::SudahTransfer,
        ]);

        $this->assertFalse($unit->status->perluTindakanAdmin());
        $this->assertFalse($unit->status->masihAset());
    }

    public function test_regular_belum_lengkap_tanpa_ppn_dan_total(): void
    {
        // Kolom wajib jalur Regular: PPN dan total transfer harus terisi.
        // Keduanya diisi otomatis saat simpan, jadi unit baru selalu lengkap —
        // yang diuji di sini adalah kalau nilainya benar-benar kosong.
        $unit = $this->unit(1_000_000, ['via' => ViaPenjualan::Regular]);

        $this->assertTrue($unit->blokAdminLengkap());

        $unit->nilai_ppn_11_reg = null;
        $this->assertFalse($unit->blokAdminLengkap());
    }

    public function test_rs_belum_lengkap_tanpa_nomor_invoice(): void
    {
        $unit = $this->unit(1_000_000, [
            'via' => ViaPenjualan::RS,
            'no_invoice' => null,
        ]);

        $this->assertFalse($unit->blokAdminLengkap());

        $unit->no_invoice = 'INV/2026/001';
        $this->assertTrue($unit->blokAdminLengkap());
    }
}
