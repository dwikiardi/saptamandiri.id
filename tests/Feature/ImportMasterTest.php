<?php

namespace Tests\Feature;

use App\Models\Barang;
use App\Models\BarangVarian;
use App\Models\Customer;
use App\Models\Gudang;
use App\Models\Marketing;
use App\Models\Perantara;
use App\Models\Setting;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Plan §F1 — impor data master dari Excel yang sudah dinormalisasi.
 *
 * Angka harapan diambil langsung dari jumlah baris berkas sumber:
 * 11 gudang, 18 marketing, 41 produk (46 varian), 177 PT/RS, 66 perantara.
 */
class ImportMasterTest extends TestCase
{
    use RefreshDatabase;

    public function test_impor_menghasilkan_jumlah_baris_yang_benar(): void
    {
        $this->artisan('smi:import-master')->assertSuccessful();

        $this->assertSame(11, Gudang::count());
        $this->assertSame(18, Marketing::count());
        $this->assertSame(41, Barang::count());
        $this->assertSame(46, BarangVarian::count());
        $this->assertSame(177, Customer::count());
        $this->assertSame(66, Perantara::count());
        $this->assertSame(3, Setting::count());
    }

    public function test_impor_aman_dijalankan_berulang(): void
    {
        $this->artisan('smi:import-master')->assertSuccessful();
        $this->artisan('smi:import-master')->assertSuccessful();

        $this->assertSame(11, Gudang::count());
        $this->assertSame(18, Marketing::count());
        $this->assertSame(41, Barang::count());
        $this->assertSame(46, BarangVarian::count());
        $this->assertSame(177, Customer::count());
        $this->assertSame(66, Perantara::count());
    }

    public function test_nomor_baris_excel_tersimpan_untuk_jejak_audit(): void
    {
        $this->artisan('smi:import-master')->assertSuccessful();

        $nomor = BarangVarian::query()->orderBy('sumber_no')->pluck('sumber_no')->all();

        $this->assertSame(range(1, 46), array_map('intval', $nomor));
    }

    public function test_angka_tarif_tidak_ditimpa_saat_impor_diulang(): void
    {
        $this->artisan('smi:import-master')->assertSuccessful();

        Setting::set(Setting::PERSEN_SETOR_SMI, 45);

        $this->artisan('smi:import-master')->assertSuccessful();

        $this->assertSame(45.0, Setting::angka(Setting::PERSEN_SETOR_SMI));
    }

    public function test_dua_baris_kembar_pt_rs_tetap_tersimpan_keduanya(): void
    {
        $this->artisan('smi:import-master')->assertSuccessful();

        $kembar = Customer::query()
            ->where('nama', 'Bali Seroni Medika - Kenak Medika Hospital Ubud')
            ->count();

        $this->assertSame(2, $kembar);
    }

    public function test_varian_walker_ukuran_berbeda_terpisah(): void
    {
        $this->artisan('smi:import-master')->assertSuccessful();

        $walker = Barang::query()
            ->where('nama', 'E-LIFE D1 Walker')
            ->with('varians')
            ->firstOrFail();

        $this->assertCount(2, $walker->varians);
        // Keputusan klien Step 2/A3: satu kode untuk dua ukuran (MWKFS03) diganti
        // menjadi kode bersufiks ukuran supaya `kode_varian` unik.
        // Ditandai SEMENTARA — akan diganti bila klien menerbitkan kode resmi.
        // Catatan: desain awal memang mengizinkan kode sama antar ukuran
        // (unique gabungan `varians_unik`), jadi keputusan ini perlu ditinjau.
        $this->assertSame(
            ['MWKFS03-11', 'MWKFS03-17'],
            $walker->varians->sortBy('sumber_no')->pluck('kode_varian')->all(),
        );
        $this->assertSame(
            ['D1 Walker 11 inch (Short)', 'D1 Walker 17 inch (Standard)'],
            $walker->varians->sortBy('sumber_no')->pluck('nama_varian')->all(),
        );
    }
}
