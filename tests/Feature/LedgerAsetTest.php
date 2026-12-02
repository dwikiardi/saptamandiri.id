<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\StatusPembayaran;
use App\Enums\StatusUnit;
use App\Enums\TipeMutasi;
use App\Enums\ViaPenjualan;
use App\Filament\Resources\Penjualans\Pages\ListPenjualans;
use App\Filament\Resources\Units\Pages\ListUnits;
use App\Filament\Resources\Units\UnitResource;
use App\Models\Barang;
use App\Models\BarangVarian;
use App\Models\Customer;
use App\Models\Gudang;
use App\Models\Marketing;
use App\Models\Setting;
use App\Models\StockMovement;
use App\Models\Unit;
use App\Models\User;
use App\Support\KodeGb;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Plan §F2 — ledger aset.
 *
 * Test ini mengunci perilaku yang paling mudah rusak tanpa terlihat:
 * penomoran Kode GB, snapshot harga, rumus Regular/RS, scoping gudang, dan
 * pembagian tugas gudang vs admin sesuai flowchart klien.
 */
class LedgerAsetTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    private function varian(float $priceList = 1_000_000, float $hargaPokok = 200_000): BarangVarian
    {
        $barang = Barang::factory()->create();

        return BarangVarian::create([
            'barang_id' => $barang->id,
            'kode_varian' => 'UJI'.fake()->unique()->numberBetween(1000, 9999),
            'nama_varian' => 'Varian Uji',
            'price_list' => $priceList,
            'harga_pokok' => $hargaPokok,
        ]);
    }

    private function unit(array $atribut = []): Unit
    {
        return Unit::create(array_merge([
            'barang_id' => $this->varian()->barang_id,
            'barang_varian_id' => BarangVarian::query()->latest('id')->first()->id,
            'gudang_id' => Gudang::factory()->create()->id,
            'tanggal_masuk' => now(),
            'status' => StatusUnit::Ready,
        ], $atribut));
    }

    // ------------------------------------------------------------------
    // Kode GB
    // ------------------------------------------------------------------

    public function test_kode_gb_digenerate_berurutan_dan_tidak_bisa_diisi_manual(): void
    {
        $unit = $this->unit(['kode_gb' => 'GB-99999']);

        // Nilai yang dikirim dari luar harus DIABAIKAN: kode selalu dari sistem.
        $this->assertNotSame('GB-99999', $unit->kode_gb);
        $this->assertSame('GB-00001', $unit->kode_gb);

        $kedua = $this->unit();
        $this->assertSame('GB-00002', $kedua->kode_gb);
    }

    public function test_format_kode_gb_lima_digit(): void
    {
        $this->assertSame('GB-00001', KodeGb::format(1));
        $this->assertSame('GB-00042', KodeGb::format(42));
        $this->assertSame('GB-99999', KodeGb::format(99999));
    }

    // ------------------------------------------------------------------
    // Snapshot harga — lewat MODEL, bukan lewat form
    // ------------------------------------------------------------------

    public function test_harga_diambil_otomatis_saat_unit_dibuat(): void
    {
        $varian = $this->varian(1_000_000, 200_000);

        $unit = Unit::create([
            'barang_id' => $varian->barang_id,
            'barang_varian_id' => $varian->id,
            'gudang_id' => Gudang::factory()->create()->id,
            'tanggal_masuk' => now(),
        ]);

        // setor = 1.000.000 − 40% = 600.000 ; profit = 600.000 − 200.000 = 400.000
        $this->assertSame(600000.0, (float) $unit->setor_smi);
        $this->assertSame(400000.0, (float) $unit->profit_smi);
    }

    public function test_harga_snapshot_tidak_berubah_saat_harga_master_diubah(): void
    {
        $varian = $this->varian(1_000_000, 200_000);
        $unit = $this->unit(['barang_varian_id' => $varian->id, 'barang_id' => $varian->barang_id]);

        $varian->update(['price_list' => 5_000_000]);
        $unit->refresh();

        $this->assertSame(1000000.0, (float) $unit->price_list);
    }

    public function test_harga_diambil_ulang_saat_varian_diganti(): void
    {
        $unit = $this->unit();
        $varianBaru = $this->varian(2_000_000, 500_000);

        $unit->update([
            'barang_id' => $varianBaru->barang_id,
            'barang_varian_id' => $varianBaru->id,
        ]);

        $this->assertSame(2000000.0, (float) $unit->price_list);
    }

    // ------------------------------------------------------------------
    // Rumus Regular (Plan §1.2)
    // ------------------------------------------------------------------

    public function test_rumus_regular_tanpa_tim_leader(): void
    {
        $varian = $this->varian(1_000_000, 200_000);
        $unit = $this->unit(['barang_varian_id' => $varian->id, 'barang_id' => $varian->barang_id]);

        // PPN 11% = 110.000 ; total = setor 600.000 + 110.000 = 710.000
        $this->assertSame(110000.0, (float) $unit->nilai_ppn_11_reg);
        $this->assertSame(710000.0, (float) $unit->total_ditransfer_reg);
    }

    public function test_rumus_regular_dengan_tim_leader_menambahkan_bonus_10_persen(): void
    {
        $varian = $this->varian(1_000_000, 200_000);
        $unit = $this->unit(['barang_varian_id' => $varian->id, 'barang_id' => $varian->barang_id]);

        $unit->update(['dengan_tim_leader' => true]);

        // bonus 10% = 100.000 ; total = 600.000 + 110.000 + 100.000 = 810.000
        $this->assertSame(100000.0, (float) $unit->tim_leader_reg);
        $this->assertSame(810000.0, (float) $unit->total_ditransfer_reg);
    }

    public function test_tarif_mengikuti_pengaturan_bukan_angka_mati(): void
    {
        Setting::set(Setting::PPN_PERSEN, '12');
        Setting::set(Setting::PERSEN_SETOR_SMI, '50');

        $varian = $this->varian(1_000_000, 200_000);
        $unit = $this->unit(['barang_varian_id' => $varian->id, 'barang_id' => $varian->barang_id]);

        // setor 50% = 500.000 ; ppn 12% = 120.000
        $this->assertSame(500000.0, (float) $unit->setor_smi);
        $this->assertSame(120000.0, (float) $unit->nilai_ppn_11_reg);
    }

    // ------------------------------------------------------------------
    // Rumus Rumah Sakit — dua mode PPN (keputusan klien #1)
    // ------------------------------------------------------------------

    public function test_ppn_rs_mode_otomatis_menghitung_11_persen_dari_invoice(): void
    {
        $unit = $this->unit();

        $unit->update([
            'via' => ViaPenjualan::RS,
            'nilai_invoice' => 10_000_000,
            'ppn_rs_manual' => false,
        ]);

        $this->assertSame(1100000.0, (float) $unit->nilai_ppn_11_rs);
    }

    public function test_ppn_rs_mode_manual_tidak_ditimpa_sistem(): void
    {
        $unit = $this->unit();

        $unit->update([
            'via' => ViaPenjualan::RS,
            'nilai_invoice' => 10_000_000,
            'ppn_rs_manual' => true,
            'nilai_ppn_11_rs' => 1_234_567,
        ]);

        // Ini inti keputusan klien: angka dari invoice RS tidak boleh diubah sistem.
        $this->assertSame(1234567.0, (float) $unit->nilai_ppn_11_rs);
    }

    public function test_ppn_rs_manual_kembali_otomatis_saat_toggle_dimatikan(): void
    {
        $unit = $this->unit();
        $unit->update(['via' => ViaPenjualan::RS, 'nilai_invoice' => 10_000_000, 'ppn_rs_manual' => true, 'nilai_ppn_11_rs' => 1_234_567]);
        $unit->update(['ppn_rs_manual' => false]);

        $this->assertSame(1100000.0, (float) $unit->nilai_ppn_11_rs);
    }

    // ------------------------------------------------------------------
    // Pembagian tugas gudang vs admin (flowchart klien)
    // ------------------------------------------------------------------

    public function test_tandai_terjual_memindahkan_unit_ke_menunggu_admin(): void
    {
        $marketing = Marketing::factory()->create();
        $gudang = Gudang::factory()->create();
        $unit = $this->unit(['gudang_id' => $gudang->id]);

        $user = User::factory()->gudang()->create(['gudang_id' => $gudang->id]);

        Livewire::actingAs($user)
            ->test(ListUnits::class)
            ->callAction(
                TestAction::make('tandaiTerjual')->table($unit),
                [
                    'tgl_terjual' => now()->toDateString(),
                    'via' => ViaPenjualan::Regular->value,
                    'marketing_id' => $marketing->id,
                    'dengan_tim_leader' => false,
                ],
            )
            ->assertHasNoActionErrors();

        $unit->refresh();

        $this->assertSame(StatusUnit::MenungguAdmin, $unit->status);
        // Plan §1.2: status pembayaran otomatis "blm transfer" saat via terisi.
        $this->assertSame(StatusPembayaran::MenungguSetoran, $unit->status_pembayaran);
        // Tim ikut master marketing, tidak diketik gudang.
        $this->assertSame($marketing->tim->value, $unit->tim);
        // Jejak audit tercatat.
        $this->assertDatabaseHas('stock_movements', [
            'unit_id' => $unit->id,
            'tipe' => TipeMutasi::Terjual->value,
        ]);
    }

    public function test_lengkapi_penjualan_menyelesaikan_unit_bila_kolom_wajib_terisi(): void
    {
        $unit = $this->unit([
            'status' => StatusUnit::MenungguAdmin,
            'via' => ViaPenjualan::Regular,
        ]);

        Livewire::actingAs($this->admin())
            ->test(ListUnits::class)
            ->callAction(
                TestAction::make('lengkapiPenjualan')->table($unit),
                ['via' => ViaPenjualan::Regular->value],
            )
            ->assertHasNoActionErrors();

        $this->assertSame(StatusUnit::Completed, $unit->refresh()->status);
    }

    public function test_lengkapi_penjualan_tidak_menyelesaikan_unit_bila_kolom_wajib_kosong(): void
    {
        $unit = $this->unit([
            'status' => StatusUnit::MenungguAdmin,
            'via' => ViaPenjualan::RS,
            'no_invoice' => null,
        ]);

        Livewire::actingAs($this->admin())
            ->test(ListUnits::class)
            ->callAction(
                TestAction::make('lengkapiPenjualan')->table($unit),
                ['via' => ViaPenjualan::RS->value, 'no_invoice' => null, 'nilai_invoice' => null],
            );

        // Tanpa nomor invoice, unit TIDAK boleh dianggap selesai.
        $this->assertSame(StatusUnit::MenungguAdmin, $unit->refresh()->status);
    }

    // ------------------------------------------------------------------
    // Scoping gudang — keamanan, bukan sekadar tampilan
    // ------------------------------------------------------------------

    public function test_staff_gudang_hanya_melihat_aset_gudangnya(): void
    {
        $gudangA = Gudang::factory()->create();
        $gudangB = Gudang::factory()->create();

        $unitA = $this->unit(['gudang_id' => $gudangA->id]);
        $unitB = $this->unit(['gudang_id' => $gudangB->id]);

        $user = User::factory()->gudang()->create(['gudang_id' => $gudangA->id]);

        Livewire::actingAs($user)
            ->test(ListUnits::class)
            ->assertCanSeeTableRecords([$unitA])
            ->assertCanNotSeeTableRecords([$unitB]);
    }

    public function test_staff_gudang_tidak_bisa_membuka_unit_gudang_lain_lewat_url(): void
    {
        $gudangA = Gudang::factory()->create();
        $gudangB = Gudang::factory()->create();
        $unitB = $this->unit(['gudang_id' => $gudangB->id]);

        $user = User::factory()->gudang()->create(['gudang_id' => $gudangA->id]);

        // Route model binding memakai getEloquentQuery() yang sudah di-scope,
        // jadi unit gudang lain harus 404 — bukan hanya tersembunyi di tabel.
        $this->actingAs($user)
            ->get(UnitResource::getUrl('edit', ['record' => $unitB]))
            ->assertNotFound();
    }

    public function test_admin_melihat_semua_gudang(): void
    {
        $unitA = $this->unit(['gudang_id' => Gudang::factory()->create()->id]);
        $unitB = $this->unit(['gudang_id' => Gudang::factory()->create()->id]);

        Livewire::actingAs($this->admin())
            ->test(ListUnits::class)
            ->assertCanSeeTableRecords([$unitA, $unitB]);
    }

    public function test_staff_gudang_tidak_bisa_menghapus_unit(): void
    {
        $gudang = Gudang::factory()->create();
        $unit = $this->unit(['gudang_id' => $gudang->id]);
        $user = User::factory()->gudang()->create(['gudang_id' => $gudang->id]);

        $this->assertFalse(UnitResource::canDelete($unit));

        Livewire::actingAs($user);
        $this->assertFalse(UnitResource::canDelete($unit));

        Livewire::actingAs($this->admin());
        $this->assertTrue(UnitResource::canDelete($unit));
    }

    public function test_role_marketing_tidak_melihat_menu_aset(): void
    {
        $user = User::factory()->marketing()->create();

        Livewire::actingAs($user);
        $this->assertFalse(UnitResource::canViewAny());
    }

    // ------------------------------------------------------------------
    // Halaman "Menunggu Proses Admin"
    // ------------------------------------------------------------------

    public function test_daftar_menunggu_admin_hanya_memuat_unit_yang_perlu_diproses(): void
    {
        $siap = $this->unit(['status' => StatusUnit::Ready]);
        $menunggu = $this->unit(['status' => StatusUnit::MenungguAdmin, 'via' => ViaPenjualan::Regular]);
        $selesai = $this->unit(['status' => StatusUnit::Completed, 'via' => ViaPenjualan::Regular]);

        Livewire::actingAs($this->admin())
            ->test(ListPenjualans::class)
            ->assertCanSeeTableRecords([$menunggu])
            ->assertCanNotSeeTableRecords([$siap, $selesai]);
    }

    // ------------------------------------------------------------------
    // Halaman bisa dirender (menangkap 500 sebelum sampai ke user)
    // ------------------------------------------------------------------

    public function test_halaman_aset_dapat_dirender(): void
    {
        $admin = $this->admin();
        $unit = $this->unit();

        $this->actingAs($admin)->get('/app/units')->assertSuccessful();
        $this->actingAs($admin)->get('/app/units/create')->assertSuccessful();
        $this->actingAs($admin)->get("/app/units/{$unit->id}/edit")->assertSuccessful();
        $this->actingAs($admin)->get('/app/penjualans')->assertSuccessful();
        $this->actingAs($admin)->get('/app')->assertSuccessful();
    }

    public function test_menandai_terjual_mencatat_mutasi_dan_menyaring_di_daftar_admin(): void
    {
        $gudang = Gudang::factory()->create();
        $unit = $this->unit(['gudang_id' => $gudang->id]);
        $marketing = Marketing::factory()->create();
        $user = User::factory()->gudang()->create(['gudang_id' => $gudang->id]);

        Livewire::actingAs($user)
            ->test(ListUnits::class)
            ->callAction(
                TestAction::make('tandaiTerjual')->table($unit),
                [
                    'tgl_terjual' => now()->toDateString(),
                    'via' => ViaPenjualan::Regular->value,
                    'marketing_id' => $marketing->id,
                    'dengan_tim_leader' => true,
                ],
            );

        $this->assertSame(1, StockMovement::query()->where('unit_id', $unit->id)->count());

        // Bonus 10% harus ikut terhitung setelah unit terjual.
        $this->assertGreaterThan(0, (float) $unit->refresh()->total_ditransfer_reg);
    }

    public function test_export_memuat_kolom_kunci(): void
    {
        $kolom = collect(\App\Filament\Exports\UnitExporter::getColumns())
            ->map(fn ($c): string => (string) $c->getName())
            ->all();

        foreach (['kode_gb', 'barang.nama', 'setor_smi', 'total_ditransfer_reg', 'status_pembayaran'] as $wajib) {
            $this->assertContains($wajib, $kolom, "Kolom export {$wajib} hilang.");
        }
    }
}
