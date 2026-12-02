<?php

namespace Tests\Feature;

use App\Filament\Widgets\ProdukPerBrand;
use App\Filament\Widgets\RingkasanAset;
use App\Filament\Widgets\StatistikProduk;
use App\Models\Barang;
use App\Models\BarangVarian;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Plan §B4 — widget statistik dashboard.
 */
class WidgetDashboardTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('smi:import-master')->assertSuccessful();
    }

    public function test_statistik_produk_menampilkan_angka_nyata(): void
    {
        $jumlahProduk = Barang::query()->count();
        $jumlahVarian = BarangVarian::query()->count();

        $this->assertSame(41, $jumlahProduk, 'Data master berubah — perbarui ekspektasi test.');
        $this->assertSame(46, $jumlahVarian, 'Data master berubah — perbarui ekspektasi test.');

        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(StatistikProduk::class)
            ->assertSee('Total Barang')
            ->assertSee('41')
            ->assertSee('Total Varian')
            ->assertSee('46')
            ->assertSee('Jumlah Brand')
            ->assertSee('Seluruhnya aktif');
    }

    public function test_produk_per_brand_memuat_semua_brand(): void
    {
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ProdukPerBrand::class)
            ->assertSee('Barang per Brand')
            ->assertSee('E-Life')
            ->assertSee('KEBO')
            ->assertSee('Jumlah barang');
    }

    public function test_widget_master_tersembunyi_dari_role_gudang_dan_marketing(): void
    {
        foreach (['gudang', 'marketing'] as $role) {
            $this->actingAs(User::factory()->{$role}()->create());

            $this->assertFalse(StatistikProduk::canView(), "StatistikProduk tampil untuk role {$role}.");
            $this->assertFalse(ProdukPerBrand::canView(), "ProdukPerBrand tampil untuk role {$role}.");
        }
    }

    public function test_widget_master_tampil_untuk_admin_dan_supervisor(): void
    {
        foreach (['admin', 'supervisor'] as $role) {
            $this->actingAs(User::factory()->{$role}()->create());

            $this->assertTrue(StatistikProduk::canView(), "StatistikProduk tidak tampil untuk role {$role}.");
            $this->assertTrue(ProdukPerBrand::canView(), "ProdukPerBrand tidak tampil untuk role {$role}.");
        }
    }

    /**
     * Susunan kartu Dasbor = 3-3-2.
     *
     * Dua widget ikut menumpuk di grid Dasbor: StatistikProduk (3 kartu) dan
     * RingkasanAset (5 kartu). Tiap widget memakai grid 3 kolom sendiri, jadi
     * urutannya yang menentukan bentuk baris: master dulu (3 kartu = baris
     * penuh), baru RingkasanAset (3 + 2 sisa).
     */
    public function test_kartu_dasbor_tersusun_tiga_tiga_dua(): void
    {
        $sortMaster = (int) (new \ReflectionClass(StatistikProduk::class))->getStaticPropertyValue('sort');
        $sortAset = (int) (new \ReflectionClass(RingkasanAset::class))->getStaticPropertyValue('sort');

        $this->assertLessThan(
            $sortAset,
            $sortMaster,
            'StatistikProduk harus dirender sebelum RingkasanAset, kalau tidak barisnya jadi 3-2-3.',
        );

        $this->assertSame(3, $this->jumlahKartu(StatistikProduk::class));
        $this->assertSame(5, $this->jumlahKartu(RingkasanAset::class),
            'RingkasanAset berisi 5 kartu: 3 di baris pertama, 2 di baris kedua.');
    }

    /** @param  class-string  $kelas */
    private function jumlahKartu(string $kelas): int
    {
        $this->actingAs(User::factory()->create(['role' => \App\Enums\Role::SuperAdmin]));

        $metode = new \ReflectionMethod($kelas, 'getStats');
        $metode->setAccessible(true);

        return count($metode->invoke(app($kelas)));
    }
}
