<?php

namespace Tests\Feature;

use App\Filament\Resources\BufferStocks\Pages\ListBufferStocks;
use App\Models\Barang;
use App\Models\BarangVarian;
use App\Models\BufferStock;
use App\Models\Gudang;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class BufferSortSearchTest extends TestCase
{
    use RefreshDatabase;

    public function seedBarangBuffer(): User
    {
        $gudang = Gudang::factory()->buffer()->create();
        $user = User::factory()->supervisor()->create();

        foreach ([['MAF0002', 'AFO Leaf Spring', 8], ['KB-SZ-B12', 'Anti Spasmodic Wrist', 2]] as [$kode, $nama, $jml]) {
            $barang = Barang::factory()->create(['nama' => $nama]);
            $sizes = ['S', 'M', 'L', 'XL', '2XL', '3XL', '4XL', '5XL'];
            for ($i = 0; $i < $jml; $i++) {
                $varian = BarangVarian::factory()->create([
                    'barang_id' => $barang->id,
                    'kode_varian' => $kode,
                    'nama_varian' => $nama,
                    'tipe_excel' => 'Univ',
                    'size' => $sizes[$i],
                ]);
                BufferStock::firstOrCreate(
                    ['gudang_id' => $gudang->id, 'barang_varian_id' => $varian->id],
                    ['barang_id' => $barang->id, 'qty' => 0],
                );
            }
        }

        return $user;
    }

    public function test_tabel_render_dan_cari_nama_barang(): void
    {
        $user = $this->seedBarangBuffer();
        $this->actingAs($user);

        Livewire::test(ListBufferStocks::class)
            ->assertOk()
            ->searchTable('AFO')
            ->assertOk()
            ->assertCanSeeTableRecords(BufferStock::whereHas('varian', fn ($q) => $q->where('kode_varian', 'MAF0002'))->get());
    }

    public function test_cari_size_dan_kode(): void
    {
        $user = $this->seedBarangBuffer();
        $this->actingAs($user);

        Livewire::test(ListBufferStocks::class)
            ->searchTable('B12')
            ->assertOk()
            ->assertCanSeeTableRecords(BufferStock::whereHas('varian', fn ($q) => $q->where('kode_varian', 'KB-SZ-B12'))->get());
    }

    public function test_sort_nama_barang_naik_turun(): void
    {
        $user = $this->seedBarangBuffer();
        $this->actingAs($user);

        $komponen = Livewire::test(ListBufferStocks::class);

        // Sort "Kode — Nama Barang" naik lalu turun harus jalan tanpa error SQL.
        foreach (['asc', 'desc'] as $arah) {
            $komponen->sortTable('kode_nama', $arah)->assertOk();
        }

        // Sort Size juga.
        $komponen->sortTable('size', 'asc')->assertOk();
        $komponen->sortTable('rt_lt_univ', 'desc')->assertOk();
        $komponen->sortTable('qty', 'desc')->assertOk();
    }
}
