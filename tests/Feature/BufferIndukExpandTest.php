<?php

namespace Tests\Feature;

use App\Filament\Resources\BufferStocks\Pages\ListBufferStocks;
use App\Models\Barang;
use App\Models\BarangVarian;
use App\Models\Gudang;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class BufferIndukExpandTest extends TestCase
{
    use RefreshDatabase;

    public function test_halaman_memuat_kolom_ringkasan_dan_tombol_expand(): void
    {
        $gudang = Gudang::factory()->buffer()->create();
        $user = User::factory()->supervisor()->create();
        $this->actingAs($user);

        $barang = Barang::factory()->create(['nama' => 'AFO Leaf Spring', 'keterangan' => 'MAF0002']);

        $rtS = BarangVarian::factory()->create([
            'barang_id' => $barang->id, 'kode_varian' => 'MAF0002', 'tipe_excel' => 'RT', 'size' => 'S',
            'stock_tipis' => 7, 'stock_warning' => 10, 'harga_beli_usd' => 7.00,
        ]);
        $rtM = BarangVarian::factory()->create([
            'barang_id' => $barang->id, 'kode_varian' => 'MAF0002', 'tipe_excel' => 'RT', 'size' => 'M',
            'stock_tipis' => 7, 'stock_warning' => 10, 'harga_beli_usd' => 7.00,
        ]);
        BarangVarian::factory()->create([
            'barang_id' => $barang->id, 'kode_varian' => 'MAF0002', 'tipe_excel' => 'LT', 'size' => 'L',
            'stock_tipis' => 7, 'stock_warning' => 10,
        ]);

        // Baris stok sudah dibuat otomatis oleh ListBufferStocks::getEloquentQuery()
        // (pastikanBarisGudang); cukup set qty-nya.
        foreach ([[$rtS->id, 10], [$rtM->id, 15]] as [$vid, $qty]) {
            \App\Models\BufferStock::query()
                ->where('gudang_id', $gudang->id)
                ->where('barang_varian_id', $vid)
                ->update(['qty' => $qty]);
        }

        $livewire = Livewire::test(ListBufferStocks::class)
            ->assertOk()
            ->assertSee('Stock RT / LT / Univ')
            ->assertSee('Total Stock')
            // Kode — Nama tanpa awalan brand (brand punya kolom sendiri).
            ->assertSee('MAF0002 - AFO Leaf Spring')
            // Tombol expand: ikon + di dalam sel aksi.
            ->assertSeeHtml('fi-expand-btn');

        // Baris induk = agregat, RT = 10 + 15 = 25.
        $row = \App\Filament\Resources\BufferStocks\Tables\BufferStocksTable::applyRingkasanSelect(
            Barang::query()->where('id', $barang->id)
        )->first();

        $this->assertSame(25, (int) $row->sum_rt);
        $this->assertSame(0, (int) $row->sum_lt);
        $this->assertSame(25, (int) $row->sum_qty);

        // Status di baris induk: RT/S (10) warning, RT/M (15) aman, LT/L (0)
        // tipis → 1 tipis + 1 warning. Badge muncul di HTML baris induk.
        $this->assertSame(1, (int) $row->jml_tipis);
        $this->assertSame(1, (int) $row->jml_warning);

        // Beli Pabrik ($) = total stock × harga beli pabrik per pcs.
        // 25 × $7.00 = $175.00, ditampilkan sebagai "$ 175.00".
        $this->assertSame(7.00, (float) $row->ringkasan_beli_pabrik);
        $this->assertStringContainsString('$ 175.00', $livewire->html());
    }

    public function test_detail_expand_menampilkan_baris_per_ukuran(): void
    {
        $gudang = Gudang::factory()->buffer()->create();
        $barang = Barang::factory()->create(['nama' => 'AFO Leaf Spring']);

        foreach (['XL', 'M', 'S', '2XL', 'L'] as $size) {
            // Baris buffer_stocks dibuat otomatis saat varian disimpan
            // (BarangVarian::saved → pastikanBarisVarian); cukup pakai variannya.
            BarangVarian::factory()->create([
                'barang_id' => $barang->id, 'kode_varian' => 'MAF-'.$size,
                'tipe_excel' => 'RT', 'size' => $size,
                'stock_tipis' => 7, 'stock_warning' => 10, 'harga_beli_usd' => 7.00,
            ]);
        }

        Livewire::test(\Tibras\ExpandableTable\Livewire\ExpandedTableDetail::class, [
            'recordClass' => Barang::class,
            'recordKey' => $barang->id,
            'detailComponent' => \App\Filament\Tables\BufferStockVarianTable::class,
        ])
            ->assertOk()
            ->assertSee('RT / LT / Univ')
            ->assertSee('Size')
            ->assertSee('Status Stock')
            ->assertSee('Stock Saat Ini')
            // Kolom yang dicoret user di detail harus hilang.
            ->assertDontSee('Harga Beli Pabrik')
            ->assertDontSee('Stok Masuk')
            ->assertDontSee('Penyesuaian')
            ->assertDontSee('Potensi Profit SMI');
    }

    public function test_urutan_ukuran_pakai_urutan_badan_bukan_abjad(): void
    {
        $gudang = Gudang::factory()->buffer()->create();
        $barang = Barang::factory()->create(['nama' => 'AFO Leaf Spring']);

        // Sengaja diacak; hasil harus S, M, L, XL, 2XL — bukan 2XL, L, M, S, XL.
        foreach (['2XL', 'L', 'XL', 'S', 'M'] as $size) {
            BarangVarian::factory()->create([
                'barang_id' => $barang->id, 'kode_varian' => 'MAF-'.$size,
                'tipe_excel' => 'RT', 'size' => $size,
            ]);
        }

        $html = Livewire::test(\Tibras\ExpandableTable\Livewire\ExpandedTableDetail::class, [
            'recordClass' => Barang::class,
            'recordKey' => $barang->id,
            'detailComponent' => \App\Filament\Tables\BufferStockVarianTable::class,
        ])->html();

        // Ambil baris ukuran dari sel tabel (buang snapshot Livewire).
        $sel = substr($html, strpos($html, 'fi-ta-records') ?: 0);
        preg_match_all('/fi-ta-cell-varian\\.size.*?fi-ta-text-item[^>]*>([^<]*)</su', $sel, $m);

        $this->assertSame(
            ['S', 'M', 'L', 'XL', '2XL'],
            $m[1],
            'Ukuran harus urut S → M → L → XL → 2XL, bukan abjad.',
        );
    }

    public function test_urutan_jenis_rt_dahulu_lalu_lt_lalu_univ(): void
    {
        $gudang = Gudang::factory()->buffer()->create();
        $barang = Barang::factory()->create(['nama' => 'AFO Leaf Spring']);

        // Sengaja diacak; hasil harus RT, RT, LT, Univ — bukan LT, RT, Univ, RT.
        foreach (['Univ', 'LT', 'RT', 'RT'] as $i => $tipe) {
            BarangVarian::factory()->create([
                'barang_id' => $barang->id, 'kode_varian' => 'MAF-'.$tipe.$i,
                'tipe_excel' => $tipe, 'size' => 'All Size',
            ]);
        }

        $html = Livewire::test(\Tibras\ExpandableTable\Livewire\ExpandedTableDetail::class, [
            'recordClass' => Barang::class,
            'recordKey' => $barang->id,
            'detailComponent' => \App\Filament\Tables\BufferStockVarianTable::class,
        ])->html();

        $sel = substr($html, strpos($html, 'fi-ta-records') ?: 0);
        preg_match_all('/fi-ta-cell-varian\\.tipe-excel.*?fi-badge[^>]*>([^<]*)</su', $sel, $m);

        $this->assertSame(
            ['RT', 'RT', 'LT', 'Univ'],
            $m[1],
            'Jenis harus urut RT → LT → Univ, bukan abjad.',
        );
    }
}
