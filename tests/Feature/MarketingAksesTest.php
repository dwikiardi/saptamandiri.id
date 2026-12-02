<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\StatusPembayaran;
use App\Enums\StatusUnit;
use App\Enums\ViaPenjualan;
use App\Filament\Pages\DashboardMarketing;
use App\Filament\Pages\Laporan;
use App\Filament\Pages\Pengaturan;
use App\Filament\Resources\Barangs\BarangResource;
use App\Filament\Resources\Units\UnitResource;
use App\Models\Barang;
use App\Models\BarangVarian;
use App\Models\Gudang;
use App\Models\Marketing;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * PLAN §7b — arsitektur akun marketing.
 *
 * Tahap awal dijalankan TANPA akun marketing, tetapi arsitekturnya disiapkan
 * supaya aktivasi cukup satu perubahan setelan. Test ini mengunci DUA hal:
 *
 *  1. Selama belum diaktifkan, tidak ada satu pun perubahan perilaku — semua
 *     role lama tetap seperti sebelumnya, dan marketing tidak bisa masuk.
 *  2. Begitu `smi.marketing.akses_panel` dinyalakan, marketing langsung bisa
 *     masuk, hanya melihat datanya SENDIRI, dan tetap tidak bisa membuka
 *     halaman yang bukan haknya.
 *
 * Bagian (2) penting: tanpa test ini, "tinggal aktifkan" hanya janji — kita
 * tidak tahu apakah benar-benar jalan sampai klien mengonfirmasi.
 */
class MarketingAksesTest extends TestCase
{
    use RefreshDatabase;

    private function varian(): BarangVarian
    {
        return BarangVarian::create([
            'barang_id' => Barang::factory()->create()->id,
            'kode_varian' => 'MKT'.fake()->unique()->numberBetween(1000, 9999),
            'nama_varian' => 'Varian Marketing',
            'price_list' => 1_000_000,
            'harga_pokok' => 200_000,
        ]);
    }

    private function unit(int $marketingId, array $atribut = []): Unit
    {
        $varian = $this->varian();

        return Unit::create(array_merge([
            'barang_id' => $varian->barang_id,
            'barang_varian_id' => $varian->id,
            'gudang_id' => Gudang::factory()->create()->id,
            'tanggal_masuk' => now(),
            'status' => StatusUnit::Terjual,
            'via' => ViaPenjualan::Regular,
            'tgl_terjual' => '2026-01-15',
            'status_pembayaran' => StatusPembayaran::BelumTransfer,
            'marketing_id' => $marketingId,
        ], $atribut));
    }

    private function marketingUser(): array
    {
        $marketing = Marketing::factory()->create(['nama' => 'mkt uji']);
        $user = User::factory()->marketing()->create(['marketing_id' => $marketing->id]);

        return [$marketing, $user];
    }

    // ------------------------------------------------------------------
    // 1. Selama setelan MATI — tidak ada perubahan perilaku
    // ------------------------------------------------------------------

    public function test_setelan_default_mati(): void
    {
        // Kalau ini gagal, artinya akses marketing terbuka tanpa sengaja.
        $this->assertFalse((bool) config('smi.marketing.akses_panel'));
    }

    public function test_marketing_tidak_bisa_login_saat_setelan_mati(): void
    {
        [, $user] = $this->marketingUser();

        $this->assertFalse($user->bolehMasukPanel());
        $this->actingAs($user)->get('/app')->assertForbidden();
    }

    public function test_halaman_marketing_tidak_muncul_saat_setelan_mati(): void
    {
        [, $user] = $this->marketingUser();
        $this->actingAs($user);

        $this->assertFalse(DashboardMarketing::canAccess());
        $this->assertFalse(DashboardMarketing::shouldRegisterNavigation());
    }

    public function test_role_lama_tetap_seperti_sebelumnya(): void
    {
        // Admin, supervisor, gudang tidak boleh terpengaruh setelan marketing.
        $this->assertTrue(User::factory()->admin()->create()->bolehMasukPanel());
        $this->assertTrue(User::factory()->supervisor()->create()->bolehMasukPanel());
        $this->assertTrue(User::factory()->gudang()->create()->bolehMasukPanel());
    }

    public function test_user_nonaktif_tetap_ditolak(): void
    {
        $user = User::factory()->admin()->nonaktif()->create();

        $this->assertFalse($user->bolehMasukPanel());
    }

    // ------------------------------------------------------------------
    // 2. Setelah setelan NYALA — satu langkah, langsung jalan
    // ------------------------------------------------------------------

    public function test_marketing_bisa_login_setelah_setelan_menyala(): void
    {
        config(['smi.marketing.akses_panel' => true]);
        [, $user] = $this->marketingUser();

        $this->assertTrue($user->bolehMasukPanel());
        $this->actingAs($user)->get('/app')->assertSuccessful();
    }

    public function test_halaman_marketing_muncul_setelah_setelan_menyala(): void
    {
        config(['smi.marketing.akses_panel' => true]);
        [, $user] = $this->marketingUser();
        $this->actingAs($user);

        $this->assertTrue(DashboardMarketing::canAccess());
        $this->assertTrue(DashboardMarketing::shouldRegisterNavigation());
    }

    public function test_halaman_marketing_dapat_dibuka(): void
    {
        config(['smi.marketing.akses_panel' => true]);
        [, $user] = $this->marketingUser();

        $this->actingAs($user)->get('/app/dashboard-marketing')->assertSuccessful();
    }

    // ------------------------------------------------------------------
    // 3. Batas data: marketing hanya melihat miliknya sendiri
    // ------------------------------------------------------------------

    public function test_marketing_hanya_melihat_penjualannya_sendiri(): void
    {
        config(['smi.marketing.akses_panel' => true]);

        [$milikSendiri, $user] = $this->marketingUser();
        $marketingLain = Marketing::factory()->create(['nama' => 'mkt lain']);

        $punyaSendiri = $this->unit($milikSendiri->id);
        $punyaOrangLain = $this->unit($marketingLain->id);

        $this->actingAs($user);

        $terlihat = Unit::query()->untukPengguna()->pluck('id')->all();

        $this->assertContains($punyaSendiri->id, $terlihat);
        $this->assertNotContains($punyaOrangLain->id, $terlihat, 'Marketing tidak boleh melihat penjualan marketing lain.');
    }

    public function test_ringkasan_marketing_hanya_menghitung_miliknya(): void
    {
        config(['smi.marketing.akses_panel' => true]);

        [$milikSendiri, $user] = $this->marketingUser();
        $marketingLain = Marketing::factory()->create(['nama' => 'mkt lain']);

        $this->unit($milikSendiri->id);
        $this->unit($milikSendiri->id);
        $this->unit($marketingLain->id);

        $this->actingAs($user);

        $ringkasan = Livewire::test(DashboardMarketing::class)->instance()->ringkasan();

        $this->assertSame(2, $ringkasan['terjual_tahun_pcs']);
    }

    public function test_marketing_tidak_bisa_membuka_ledger_unit(): void
    {
        config(['smi.marketing.akses_panel' => true]);
        [, $user] = $this->marketingUser();
        $this->actingAs($user);

        // Ledger aset bukan halaman marketing — mereka hanya melihat
        // ringkasan penjualan sendiri, bukan stok gudang.
        $this->assertFalse(UnitResource::canViewAny());
    }

    public function test_marketing_tidak_bisa_membuka_laporan_perusahaan(): void
    {
        config(['smi.marketing.akses_panel' => true]);
        [, $user] = $this->marketingUser();
        $this->actingAs($user);

        // Laporan memuat data SEMUA gudang & marketing. Kalau ini gagal,
        // akun marketing jadi celah membaca data seluruh perusahaan.
        $this->assertFalse(Laporan::canAccess());
        $this->get('/app/laporan')->assertForbidden();
    }

    public function test_marketing_tidak_bisa_membuka_pengaturan_tarif(): void
    {
        config(['smi.marketing.akses_panel' => true]);
        [, $user] = $this->marketingUser();
        $this->actingAs($user);

        $this->assertFalse(Pengaturan::canAccess());
        $this->get('/app/pengaturan')->assertForbidden();
    }

    public function test_marketing_tidak_bisa_membuka_master_data(): void
    {
        config(['smi.marketing.akses_panel' => true]);
        [, $user] = $this->marketingUser();
        $this->actingAs($user);

        $this->assertFalse(BarangResource::canViewAny());
        $this->get('/app/barangs')->assertForbidden();
    }

    public function test_marketing_tanpa_relasi_tidak_melihat_apa_pun(): void
    {
        config(['smi.marketing.akses_panel' => true]);
        // User marketing yang belum dihubungkan ke master marketing.
        $user = User::factory()->marketing()->create(['marketing_id' => null]);

        $marketingLain = Marketing::factory()->create(['nama' => 'mkt lain']);
        $this->unit($marketingLain->id);

        $this->actingAs($user);

        // Tidak boleh jatuh ke "lihat semua" hanya karena relasinya kosong.
        $this->assertSame(0, Unit::query()->untukPengguna()->count());
    }

    // ------------------------------------------------------------------
    // 4. Admin & supervisor tetap melihat semua
    // ------------------------------------------------------------------

    public function test_admin_tetap_melihat_semua(): void
    {
        $marketing = Marketing::factory()->create(['nama' => 'mkt uji']);
        $this->unit($marketing->id);

        $this->actingAs(User::factory()->admin()->create());

        $this->assertSame(1, Unit::query()->untukPengguna()->count());
    }

    public function test_admin_tidak_memakai_halaman_marketing(): void
    {
        config(['smi.marketing.akses_panel' => true]);
        $this->actingAs(User::factory()->admin()->create());

        // Admin sudah punya Laporan yang lebih lengkap — tidak perlu duplikat.
        $this->assertFalse(DashboardMarketing::canAccess());
    }

    public function test_laporan_tetap_bisa_dibuka_admin_dan_supervisor(): void
    {
        foreach ([User::factory()->admin()->create(), User::factory()->supervisor()->create()] as $user) {
            $this->actingAs($user);
            $this->assertTrue(Laporan::canAccess());
        }

        // Gudang BOLEH — tetapi terkunci ke gudangnya sendiri. Ini perilaku
        // yang sudah disetujui di paket F4; jangan diubah tanpa keputusan baru.
        $gudang = Gudang::factory()->create();
        $this->actingAs(User::factory()->gudang()->create(['gudang_id' => $gudang->id]));
        $this->assertTrue(Laporan::canAccess());
        Livewire::test(Laporan::class)->assertSet('gudang_id', $gudang->id);

        // Marketing TIDAK boleh: laporan memuat data seluruh perusahaan.
        config(['smi.marketing.akses_panel' => true]);
        [, $mkt] = $this->marketingUser();
        $this->actingAs($mkt);
        $this->assertFalse(Laporan::canAccess());
    }

    public function test_pengaturan_tetap_admin_saja(): void
    {
        // Supervisor DITOLAK: tarif & persentase itu ranah admin, dan test
        // lama AksesPanelTest sudah menuntut begitu. Trait AksesTerbatas
        // sengaja tidak melonggarkan ini.
        $this->actingAs(User::factory()->admin()->create());
        $this->assertTrue(Pengaturan::canAccess());

        $this->actingAs(User::factory()->supervisor()->create());
        $this->assertFalse(Pengaturan::canAccess());

        $this->actingAs(User::factory()->gudang()->create());
        $this->assertFalse(Pengaturan::canAccess());
    }

    public function test_role_gudang_tetap_terkunci_ke_gudangnya(): void
    {
        $gudangA = Gudang::factory()->create();
        $gudangB = Gudang::factory()->create();
        $marketing = Marketing::factory()->create(['nama' => 'mkt uji']);

        $unitA = $this->unit($marketing->id, ['gudang_id' => $gudangA->id]);
        $unitB = $this->unit($marketing->id, ['gudang_id' => $gudangB->id]);

        $user = User::factory()->gudang()->create(['gudang_id' => $gudangA->id]);
        $this->actingAs($user);

        $terlihat = Unit::query()->untukPengguna()->pluck('id')->all();

        $this->assertContains($unitA->id, $terlihat);
        $this->assertNotContains($unitB->id, $terlihat);
    }
}
