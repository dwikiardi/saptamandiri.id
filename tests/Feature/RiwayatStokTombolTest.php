<?php

namespace Tests\Feature;

use App\Filament\Resources\BufferStocks\Pages\ListBufferStocks;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Tombol Riwayat harus benar-benar terpasang di halaman Stok Buffer, bukan
 * cuma terdefinisi di kelasnya.
 *
 * Catatan harness: `mountAction()` TIDAK merender HTML modal di lingkungan test
 * Livewire (tombol lama `barangMasuk` pun tidak), jadi isi modal diuji terpisah
 * dengan merender blade-nya langsung — lihat RiwayatStokBufferTest.
 */
class RiwayatStokTombolTest extends TestCase
{
    use RefreshDatabase;

    public function test_tombol_riwayat_sejajar_dengan_barang_masuk_dan_keluar(): void
    {
        $halaman = Livewire::actingAs(User::factory()->supervisor()->create())
            ->test(ListBufferStocks::class)
            ->assertActionExists('barangMasuk')
            ->assertActionExists('barangKeluar')
            ->assertActionExists('riwayatStok')
            ->assertActionHasLabel('riwayatStok', 'Riwayat');

        $html = $halaman->html();

        foreach (['Barang Masuk', 'Barang Keluar', 'Riwayat'] as $label) {
            $this->assertStringContainsString(
                $label,
                $html,
                'Ketiga tombol harus tampil berdampingan di atas tabel.',
            );
        }
    }

    public function test_modal_riwayat_bisa_dipasang(): void
    {
        Livewire::actingAs(User::factory()->supervisor()->create())
            ->test(ListBufferStocks::class)
            ->mountAction('riwayatStok')
            ->assertActionMounted('riwayatStok');
    }
}
