<?php

namespace Tests\Feature;

use App\Enums\GudangTipe;
use App\Filament\Widgets\DashboardBuffer;
use App\Models\Barang;
use App\Models\BarangVarian;
use App\Models\Gudang;
use App\Models\User;
use App\Support\PengambilanBuffer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Dashboard Gudang Buffer — lima blok sheet Excel.
 *
 * Yang diuji bukan tata letaknya, tapi tiga janji yang bisa rusak diam-diam:
 * angkanya dihitung dari database, Status Stock hanya memakai dua kata
 * (warning/menipis), dan "masuk terbanyak" dibaca dari jejak audit sehingga
 * tidak berubah saat barangnya diambil ke siap edar.
 */
class DashboardBufferTest extends TestCase
{
    use RefreshDatabase;

    private function gudangBuffer(): Gudang
    {
        return Gudang::factory()->create(['tipe' => GudangTipe::Buffer, 'aktif' => true]);
    }

    private function varian(Barang $barang, string $tipe, string $size, array $harga = []): BarangVarian
    {
        return BarangVarian::create(array_merge([
            'barang_id' => $barang->id,
            'kode_varian' => 'MAF0002',
            'nama_varian' => 'AFO Leaf Spring',
            'tipe_excel' => $tipe,
            'size' => $size,
            'harga_beli_usd' => 7.00,
            'price_list' => 175000,
            'harga_pokok' => 100000,
            'aktif' => true,
        ], $harga));
    }

    private function stok(int $gudangId, int $varianId, int $qty): void
    {
        PengambilanBuffer::tambahStok($gudangId, $varianId, $qty, [
            'tanggal' => now()->toDateString(),
        ]);
    }

    public function test_dashboard_menghitung_aset_satu_query(): void
    {
        $buffer = $this->gudangBuffer();
        $barang = Barang::factory()->create(['nama' => 'AFO Leaf Spring', 'brand' => 'Elife']);
        $varian = $this->varian($barang, 'RT', 'S');

        $this->stok($buffer->id, $varian->id, 5);

        Livewire::actingAs(User::factory()->supervisor()->create())
            ->test(DashboardBuffer::class)
            ->assertOk()
            ->assertSee('Dashboard total Seluruh aset stock gudang Buffer Stock')
            ->assertSee('total stock pcs')
            ->assertSee('harga beli ke pabrik ($)')
            ->assertSee('potensi profit SMI')
            ->assertSee('5 pcs')
            ->assertSee('$ 35.00')
            ->assertDontSee('Dashboard Total Aset Perbrand');

        $agregat = app(DashboardBuffer::class)->agregat('Elife');

        $this->assertSame(5, $agregat['pcs']);
        $this->assertSame(35.0, $agregat['beli_usd']);
        $this->assertSame(875000.0, $agregat['pricelist']);
        $this->assertSame(500000.0, $agregat['pokok']);
    }

    public function test_pilihan_singkat_menampilkan_stok_tersedia(): void
    {
        $buffer = $this->gudangBuffer();
        $barang = Barang::factory()->create(['nama' => 'AFO Leaf Spring']);
        $varian = $this->varian($barang, 'RT', 'S');
        $this->stok($buffer->id, $varian->id, 9);

        $page = Livewire::actingAs(User::factory()->supervisor()->create())
            ->test(DashboardBuffer::class);

        $page->assertSee('Dashboard dalam bentuk pilihan singkat')
            ->assertSee('Stock tersedia');

        // Kombinasi belum dipilih → 0, bukan error.
        $this->assertSame(0, $page->instance()->stokTersedia());

        $page->set('data.barang_id', $barang->id)
            ->set('data.tipe', 'RT')
            ->set('data.size', 'S')
            ->assertSee('9 pcs');

        $this->assertSame(9, $page->instance()->stokTersedia());
    }

    public function test_status_stock_hanya_dua_kata(): void
    {
        $buffer = $this->gudangBuffer();
        $barang = Barang::factory()->create(['nama' => 'AFO Leaf Spring']);

        // Ambang: tipis 3, warning 10.
        $menipis = $this->varian($barang, 'RT', 'S', ['stock_tipis' => 3, 'stock_warning' => 10]);
        $warning = $this->varian($barang, 'RT', 'M', ['stock_tipis' => 3, 'stock_warning' => 10]);
        $aman = $this->varian($barang, 'RT', 'L', ['stock_tipis' => 3, 'stock_warning' => 10]);

        $this->stok($buffer->id, $menipis->id, 2);
        $this->stok($buffer->id, $warning->id, 8);
        $this->stok($buffer->id, $aman->id, 40);

        $page = app(DashboardBuffer::class);
        $baris = collect($page->stokMenipis()->items())->keyBy('id');

        $this->assertTrue($baris->has($menipis->id), 'Sisa 2 dengan ambang tipis 3 harus masuk daftar order.');
        $this->assertTrue($baris->has($warning->id), 'Sisa 8 dengan ambang warning 10 harus masuk daftar order.');
        $this->assertFalse($baris->has($aman->id), 'Sisa 40 jauh di atas ambang — tidak boleh minta diorder.');

        $this->assertSame('Menipis', $page->labelStatus(2, 3, 10));
        $this->assertSame('Warning', $page->labelStatus(8, 3, 10));

        Livewire::actingAs(User::factory()->supervisor()->create())
            ->test(DashboardBuffer::class)
            ->assertSee('Dashboard Stock Menipis Perlu Order Kembali ke pabrik')
            ->assertSee('Menipis')
            ->assertSee('Warning');
    }

    public function test_masuk_terbanyak_dibaca_dari_jejak_audit(): void
    {
        $buffer = $this->gudangBuffer();
        $tujuan = Gudang::factory()->create(['tipe' => GudangTipe::SiapEdar]);

        $barang = Barang::factory()->create(['nama' => 'AFO Leaf Spring', 'keterangan' => 'MAF0002 - AFO Leaf Spring']);
        $varian = $this->varian($barang, 'RT', 'S');

        $this->stok($buffer->id, $varian->id, 10);

        // Sebagian diambil ke siap edar: stok terkini tinggal 6, tapi yang
        // PERNAH masuk tetap 10 dan angka itulah yang dipakai blok 5.
        PengambilanBuffer::simpan([
            'tanggal' => now()->toDateString(),
            'gudang_buffer_id' => $buffer->id,
            'gudang_siap_edar_id' => $tujuan->id,
        ], [
            [
                'barang_id' => $barang->id,
                'barang_varian_id' => $varian->id,
                'rt_lt_univ' => 'RT',
                'size' => 'S',
                'qty' => 4,
            ],
        ]);

        $page = app(DashboardBuffer::class);

        $this->assertSame(10, (int) $page->produkMasukTerbanyak()->first()->masuk);
        $this->assertSame(6, (int) \App\Models\BufferStock::query()->sum('qty'));

        Livewire::actingAs(User::factory()->supervisor()->create())
            ->test(DashboardBuffer::class)
            ->assertSee('Daftar List Product Masuk Terbanyak Ke gudang Buffer Stock periode Jan–Des')
            ->assertSee('MAF0002 - AFO Leaf Spring')
            ->assertSee('10 pcs');
    }

    /**
     * Blok 4 harus berpage — kalau tidak, 206 varian kosong mendorong blok 5
     * jauh ke bawah dan halaman jadi satu kolom panjang tanpa ujung.
     */
    public function test_stock_menipis_berpage(): void
    {
        $this->gudangBuffer();
        $barang = Barang::factory()->create(['nama' => 'AFO Leaf Spring']);

        foreach (range(1, 25) as $i) {
            $this->varian($barang, 'RT', 'S'.$i, ['stock_tipis' => 3, 'stock_warning' => 10]);
        }

        $halaman = app(DashboardBuffer::class)->stokMenipis();

        $this->assertSame(25, $halaman->total());
        $this->assertSame(10, $halaman->perPage());
        $this->assertSame(10, $halaman->count(), 'Halaman pertama tidak boleh memuat semua baris.');
        $this->assertSame(3, $halaman->lastPage());

        Livewire::actingAs(User::factory()->supervisor()->create())
            ->test(DashboardBuffer::class)
            ->assertSee('Menampilkan 1–10 dari 25 varian')
            ->call('nextPage', 'menipis')
            ->assertSee('Menampilkan 11–20 dari 25 varian');
    }

    /**
     * Blok 3 harus pakai Select Filament yang searchable — kotak cari di atas
     * daftar opsi, sama seperti dropdown di halaman lain ("biasanya kan muncul
     * dropdown baru ada search di bagian atasnya").
     */
    public function test_pilihan_singkat_pakai_select_searchable(): void
    {
        $buffer = $this->gudangBuffer();
        $barang = Barang::factory()->create([
            'nama' => 'AFO Leaf Spring',
            'keterangan' => 'MAF0002 - AFO Leaf Spring',
        ]);
        $varian = $this->varian($barang, 'RT', 'S');
        $this->stok($buffer->id, $varian->id, 7);

        $page = Livewire::actingAs(User::factory()->supervisor()->create())
            ->test(DashboardBuffer::class);

        // Nilai awal kosong; opsi barang tersedia lengkap dengan label Excel.
        $this->assertSame(0, $page->instance()->stokTersedia());
        $this->assertSame(
            [$barang->id => 'MAF0002 - AFO Leaf Spring'],
            $page->instance()->pilihanBarang(),
        );

        $page->set('data.barang_id', $barang->id)
            ->set('data.tipe', 'RT')
            ->set('data.size', 'S')
            ->assertSee('7 pcs');

        $this->assertSame(7, $page->instance()->stokTersedia());

        // Benar-benar komponen Filament, bukan <select> buatan sendiri:
        // pembungkus input Filament + dropdown searchable-nya harus ada di HTML.
        $html = $page->html();
        $this->assertStringContainsString('fi-select-input', $html);
        $this->assertStringContainsString('fi-input-wrp', $html);
    }

    public function test_marketing_tidak_bisa_membuka_dashboard_gudang(): void
    {
        Livewire::actingAs(User::factory()->marketing()->create())
            ->test(DashboardBuffer::class)
            ->assertForbidden();
    }

    /**
     * Widget harus benar-benar tampil di Dasbor — halaman baru tidak dipakai
     * karena klien ingin bloknya di Dasbor yang sudah biasa dibuka.
     */
    public function test_blok_tampil_di_halaman_dasbor(): void
    {
        $buffer = $this->gudangBuffer();
        $barang = Barang::factory()->create(['nama' => 'AFO Leaf Spring', 'brand' => 'Elife']);
        $this->stok($buffer->id, $this->varian($barang, 'RT', 'S')->id, 4);

        Livewire::actingAs(User::factory()->supervisor()->create())
            ->test(\Filament\Pages\Dashboard::class)
            ->assertOk()
            ->assertSeeLivewire(DashboardBuffer::class)
            ->assertSee('Dashboard total Seluruh aset stock gudang Buffer Stock')
            ->assertSee('Dashboard dalam bentuk pilihan singkat')
            ->assertSee('Dashboard Stock Menipis Perlu Order Kembali ke pabrik')
            ->assertSee('Daftar List Product Masuk Terbanyak Ke gudang Buffer Stock periode Jan–Des');
    }

    /**
     * Blok ini menumpuk di bawah kartu RingkasanAset di Dasbor, jadi urutannya
     * harus SETELAH widget bawaan — kalau tidak, angkanya mendorong kartu
     * ringkasan yang dibaca lebih dulu.
     */
    public function test_kartu_per_brand_dihapus_dari_dashboard(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        Livewire::test(DashboardBuffer::class)
            ->assertOk()
            ->assertDontSee('Dashboard Total Aset Perbrand')
            ->assertSee('Dashboard total Seluruh aset stock gudang Buffer Stock')
            ->assertSee('Dashboard dalam bentuk pilihan singkat');
    }

    /** Kotak NB dilepas: keterangan status sudah terbaca dari badge. */
    public function test_kotak_nb_dihapus(): void
    {
        $this->actingAs(User::factory()->supervisor()->create());

        Livewire::test(DashboardBuffer::class)
            ->assertOk()
            ->assertDontSee('NB :')
            ->assertDontSee('Bisa menampilkan dalam bentuk list barang')
            ->assertSee('Dashboard Stock Menipis Perlu Order Kembali ke pabrik');
    }

    public function test_urutan_widget_di_dasbor(): void
    {
        $this->assertSame(3, (int) (new \ReflectionClass(DashboardBuffer::class))
            ->getStaticPropertyValue('sort'));

        $this->assertGreaterThan(
            (int) (new \ReflectionClass(\App\Filament\Widgets\RingkasanBuffer::class))
                ->getStaticPropertyValue('sort'),
            (int) (new \ReflectionClass(DashboardBuffer::class))
                ->getStaticPropertyValue('sort'),
        );
    }
}
