<?php

namespace Tests\Feature;

use App\Filament\Pages\Pengaturan;
use App\Models\Barang;
use App\Models\BarangVarian;
use App\Models\Setting;
use App\Models\User;
use App\Support\Rupiah;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Plan §F1 — halaman pengaturan tarif + rumus varian.
 */
class PengaturanTarifTest extends TestCase
{
    use RefreshDatabase;

    public function test_pengaturan_tarif_dapat_dibuka_admin(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/app/pengaturan')
            ->assertSuccessful()
            ->assertSee('Tarif & Persentase');
    }

    public function test_nilai_awal_tarif_sesuai_excel(): void
    {
        $this->assertSame(11.0, Setting::angka(Setting::PPN_PERSEN));
        $this->assertSame(40.0, Setting::angka(Setting::PERSEN_SETOR_SMI));
        $this->assertSame(10.0, Setting::angka(Setting::PERSEN_TIM_LEADER));
    }

    public function test_admin_dapat_menyimpan_tarif_baru(): void
    {
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Livewire::test(Pengaturan::class)
            ->set('data.ppn_persen', '12')
            ->set('data.persen_setor_smi', '45')
            ->set('data.persen_tim_leader', '15')
            ->call('simpan')
            ->assertHasNoErrors();

        $this->assertSame(12.0, Setting::angka(Setting::PPN_PERSEN));
        $this->assertSame(45.0, Setting::angka(Setting::PERSEN_SETOR_SMI));
        $this->assertSame(15.0, Setting::angka(Setting::PERSEN_TIM_LEADER));
    }

    public function test_setor_dan_profit_varian_dihitung_otomatis(): void
    {
        Setting::set(Setting::PERSEN_SETOR_SMI, 40);

        $barang = Barang::factory()->create();

        $varian = BarangVarian::create([
            'barang_id' => $barang->id,
            'kode_varian' => 'MUJI0002',
            'nama_varian' => 'Uji Hitung',
            'price_list' => 1_000_000,
            'harga_pokok' => 100_000,
        ]);

        $this->assertSame(600000.0, (float) $varian->setor_smi);
        $this->assertSame(500000.0, (float) $varian->profit_smi);
    }

    public function test_mengubah_tarif_lalu_hitung_ulang_memperbarui_semua_varian(): void
    {
        Setting::set(Setting::PERSEN_SETOR_SMI, 40);

        $barang = Barang::factory()->create();
        $varian = BarangVarian::create([
            'barang_id' => $barang->id,
            'kode_varian' => 'MUJI0003',
            'nama_varian' => 'Uji Tarif',
            'price_list' => 1_000_000,
            'harga_pokok' => 100_000,
        ]);

        $this->assertSame(600000.0, (float) $varian->setor_smi);

        Setting::set(Setting::PERSEN_SETOR_SMI, 50);

        $admin = User::factory()->admin()->create();
        $this->actingAs($admin);

        Livewire::test(Pengaturan::class)
            ->call('hitungUlangSemuaVarian')
            ->assertHasNoErrors();

        $this->assertSame(500000.0, (float) $varian->fresh()->setor_smi);
        $this->assertSame(400000.0, (float) $varian->fresh()->profit_smi);
    }

    public function test_helper_rupiah_memformat_tanpa_desimal(): void
    {
        $this->assertSame('Rp 3.411.000', Rupiah::format(3411000));
        $this->assertSame('Rp 0', Rupiah::format(null));
    }
}
