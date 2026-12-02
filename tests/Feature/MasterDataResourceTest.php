<?php

namespace Tests\Feature;

use App\Models\Barang;
use App\Models\BarangVarian;
use App\Models\Customer;
use App\Models\Gudang;
use App\Models\Marketing;
use App\Models\Perantara;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Plan §F1 — halaman master harus benar-benar bisa dirender.
 *
 * Test ini merender tiap halaman (daftar, tambah, ubah) sehingga kesalahan
 * nama method/komponen Filament langsung ketahuan, bukan diam-diam 500.
 */
class MasterDataResourceTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    public function test_halaman_produk_dan_varian_dapat_dirender(): void
    {
        $barang = Barang::factory()->create();
        BarangVarian::factory()->count(2)->for($barang)->create();

        $admin = $this->admin();

        $this->actingAs($admin)->get('/app/barangs')->assertSuccessful();
        $this->actingAs($admin)->get('/app/barangs/create')->assertSuccessful();
        $this->actingAs($admin)->get("/app/barangs/{$barang->id}/edit")
            ->assertSuccessful()
            ->assertSee($barang->nama);
    }

    public function test_halaman_marketing_dapat_dirender(): void
    {
        $marketing = Marketing::factory()->create();
        $admin = $this->admin();

        $this->actingAs($admin)->get('/app/marketings')->assertSuccessful();
        $this->actingAs($admin)->get('/app/marketings/create')->assertSuccessful();
        $this->actingAs($admin)->get("/app/marketings/{$marketing->id}/edit")->assertSuccessful();
    }

    public function test_halaman_gudang_dapat_dirender(): void
    {
        $gudang = Gudang::factory()->create();
        $admin = $this->admin();

        $this->actingAs($admin)->get('/app/gudangs')->assertSuccessful();
        $this->actingAs($admin)->get('/app/gudangs/create')->assertSuccessful();
        $this->actingAs($admin)->get("/app/gudangs/{$gudang->id}/edit")->assertSuccessful();
    }

    public function test_halaman_pt_rs_dapat_dirender(): void
    {
        $customer = Customer::factory()->create();
        $admin = $this->admin();

        $this->actingAs($admin)->get('/app/customers')->assertSuccessful();
        $this->actingAs($admin)->get('/app/customers/create')->assertSuccessful();
        $this->actingAs($admin)->get("/app/customers/{$customer->id}/edit")->assertSuccessful();
    }

    public function test_halaman_perantara_dapat_dirender(): void
    {
        $perantara = Perantara::factory()->create();
        $admin = $this->admin();

        $this->actingAs($admin)->get('/app/perantaras')->assertSuccessful();
        $this->actingAs($admin)->get('/app/perantaras/create')->assertSuccessful();
        $this->actingAs($admin)->get("/app/perantaras/{$perantara->id}/edit")->assertSuccessful();
    }

    public function test_halaman_pengguna_dapat_dirender(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin)->get('/app/users')->assertSuccessful();
        $this->actingAs($admin)->get('/app/users/create')->assertSuccessful();
        $this->actingAs($admin)->get("/app/users/{$admin->id}/edit")->assertSuccessful();
    }

    public function test_produk_baru_dan_variannya_tersimpan(): void
    {
        $barang = Barang::factory()->create(['nama' => 'E-LIFE Uji Coba']);

        BarangVarian::create([
            'barang_id' => $barang->id,
            'kode_varian' => 'MUJI0001',
            'nama_varian' => 'Uji Coba Varian',
            'price_list' => 1_000_000,
            'harga_pokok' => 100_000,
        ]);

        $this->assertDatabaseHas('barang_varians', [
            'kode_varian' => 'MUJI0001',
            'barang_id' => $barang->id,
        ]);
    }
}
