<?php

namespace Tests\Feature;

use App\Filament\Resources\BufferRequests\Pages\CreateBufferRequest;
use App\Filament\Resources\BufferStocks\Pages\ListBufferStocks;
use App\Models\Barang;
use App\Models\BarangVarian;
use App\Models\BufferRequest;
use App\Models\Gudang;
use App\Models\Unit;
use App\Models\User;
use App\Support\PengambilanBuffer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Urutan & penamaan field Barang Keluar disamakan dengan sheet Excel klien:
 * Nomor Pengeluaran barang (otomatis), tanggal Keluar, petugas (pilihan),
 * dari Gudang, dikirim Ke gudang siap edar — lalu per baris: Nama Barang,
 * RT/LT/Univ, Size/All Size, Brand, NO.PO Pabrik, Kode Unik (GB), Lot number.
 */
class BarangKeluarUrutanExcelTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Urutan label diuji lewat HTML form yang benar-benar dirender. Komponen
     * mentah dari `fields()` belum terpasang ke container, jadi
     * `getChildComponents()` meledak kalau dipanggil di luar form hidup.
     */
    public function test_urutan_field_dokumen_mengikuti_excel(): void
    {
        Livewire::actingAs(User::factory()->supervisor()->create())
            ->test(CreateBufferRequest::class)
            ->assertSeeInOrder([
                'No. Pengambilan',
                'Tanggal',
                'Petugas',
                'Dari Gudang Buffer',
                'Ke Gudang Siap Edar',
            ]);
    }

    public function test_urutan_field_baris_mengikuti_excel(): void
    {
        $buffer = Gudang::factory()->buffer()->create();
        $tujuan = Gudang::factory()->create(['tipe' => \App\Enums\GudangTipe::SiapEdar]);

        $barang = Barang::factory()->create(['nama' => 'AFO Leaf Spring', 'brand' => 'KEBO']);
        $varian = BarangVarian::factory()->create([
            'barang_id' => $barang->id,
            'tipe_excel' => 'RT',
            'size' => 'S',
        ]);

        PengambilanBuffer::tambahStok($buffer->id, $varian->id, 3, [
            'tanggal' => now()->toDateString(),
        ]);

        // Label mentah di response Livewire JSON-escape garis miringnya, jadi
        // "RT / LT / Univ" harus ditulis `RT \/ LT \/ Univ` supaya cocok.
        Livewire::actingAs(User::factory()->supervisor()->create())
            ->test(ListBufferStocks::class)
            ->mountAction('barangKeluar')
            ->fillForm([
                'tanggal' => now()->toDateString(),
                'gudang_buffer_id' => $buffer->id,
                'gudang_siap_edar_id' => $tujuan->id,
                'items' => [
                    ['barang_id' => $barang->id, 'rt_lt_univ' => 'RT', 'size' => 'S'],
                ],
            ])
            ->assertSeeInOrder([
                'mountedActionSchema0.items.0.rt_lt_univ',
                'mountedActionSchema0.items.0.size',
                'mountedActionSchema0.items.0.brand',
                'mountedActionSchema0.items.0.no_po_pabrik',
                'mountedActionSchema0.items.0.kode_gb',
                'mountedActionSchema0.items.0.lot_number',
            ]);
    }

    public function test_petugas_tersimpan_dan_bisa_berbeda_dari_pencatat(): void
    {
        $buffer = Gudang::factory()->buffer()->create();
        $tujuan = Gudang::factory()->create(['tipe' => \App\Enums\GudangTipe::SiapEdar]);

        $barang = Barang::factory()->create(['nama' => 'AFO Leaf Spring']);
        $varian = BarangVarian::factory()->create([
            'barang_id' => $barang->id,
            'tipe_excel' => 'RT',
            'size' => 'S',
        ]);

        PengambilanBuffer::tambahStok($buffer->id, $varian->id, 3, [
            'tanggal' => now()->toDateString(),
        ]);

        $akun = User::factory()->supervisor()->create();
        $petugas = User::factory()->create(['name' => 'Supri']);

        $dokumen = PengambilanBuffer::simpan([
            'tanggal' => now()->toDateString(),
            'gudang_buffer_id' => $buffer->id,
            'gudang_siap_edar_id' => $tujuan->id,
            'petugas_id' => $petugas->id,
        ], [
            [
                'barang_id' => $barang->id,
                'barang_varian_id' => $varian->id,
                'rt_lt_univ' => 'RT',
                'size' => 'S',
                'no_po_pabrik' => 'PO/BARIS/7',
                'lot_number' => 'LOT-BARIS-1',
            ],
        ], $akun);

        $this->assertSame($petugas->id, $dokumen->petugas_id);
        $this->assertSame($akun->id, $dokumen->user_id, 'Akun yang menyimpan tetap tercatat terpisah.');
        $this->assertSame('Supri', $dokumen->petugas?->name);

        $baris = $dokumen->items()->firstOrFail();
        $this->assertSame('PO/BARIS/7', $baris->no_po_pabrik);
        $this->assertSame('LOT-BARIS-1', $baris->lot_number);

        $unit = Unit::query()->firstOrFail();
        $this->assertSame('PO/BARIS/7', $unit->no_po_pabrik, 'Unit mewarisi PO dari BARIS-nya.');
        $this->assertSame('LOT-BARIS-1', $unit->lot_number, 'Unit mewarisi lot dari BARIS-nya.');
    }

    public function test_dua_baris_boleh_punya_po_dan_lot_berbeda(): void
    {
        $buffer = Gudang::factory()->buffer()->create();
        $tujuan = Gudang::factory()->create(['tipe' => \App\Enums\GudangTipe::SiapEdar]);

        $barang = Barang::factory()->create(['nama' => 'AFO Leaf Spring']);
        $varian = BarangVarian::factory()->create([
            'barang_id' => $barang->id,
            'tipe_excel' => 'RT',
            'size' => 'S',
        ]);

        PengambilanBuffer::tambahStok($buffer->id, $varian->id, 4, [
            'tanggal' => now()->toDateString(),
        ]);

        $dasar = [
            'barang_id' => $barang->id,
            'barang_varian_id' => $varian->id,
            'rt_lt_univ' => 'RT',
            'size' => 'S',
        ];

        $dokumen = PengambilanBuffer::simpan([
            'tanggal' => now()->toDateString(),
            'gudang_buffer_id' => $buffer->id,
            'gudang_siap_edar_id' => $tujuan->id,
        ], [
            $dasar + ['no_po_pabrik' => 'PO-A', 'lot_number' => 'LOT-A'],
            $dasar + ['no_po_pabrik' => 'PO-B', 'lot_number' => 'LOT-B'],
        ]);

        $this->assertSame(
            ['PO-A', 'PO-B'],
            $dokumen->items()->orderBy('id')->pluck('no_po_pabrik')->all(),
            'Satu pengeluaran boleh memuat beberapa PO.',
        );

        $this->assertSame(
            ['LOT-A', 'LOT-B'],
            Unit::query()->orderBy('kode_gb')->pluck('lot_number')->all(),
            'Tiap unit membawa lot barisnya sendiri, bukan lot baris pertama.',
        );
    }

    public function test_ringkasan_dokumen_memakai_baris_pertama(): void
    {
        $buffer = Gudang::factory()->buffer()->create();
        $tujuan = Gudang::factory()->create(['tipe' => \App\Enums\GudangTipe::SiapEdar]);

        $barang = Barang::factory()->create(['nama' => 'AFO Leaf Spring']);
        $varian = BarangVarian::factory()->create([
            'barang_id' => $barang->id,
            'tipe_excel' => 'RT',
            'size' => 'S',
        ]);

        PengambilanBuffer::tambahStok($buffer->id, $varian->id, 2, [
            'tanggal' => now()->toDateString(),
        ]);

        $dokumen = PengambilanBuffer::simpan([
            'tanggal' => now()->toDateString(),
            'gudang_buffer_id' => $buffer->id,
            'gudang_siap_edar_id' => $tujuan->id,
        ], [
            [
                'barang_id' => $barang->id,
                'barang_varian_id' => $varian->id,
                'rt_lt_univ' => 'RT',
                'size' => 'S',
                'no_po_pabrik' => 'PO-PERTAMA',
                'lot_number' => 'LOT-PERTAMA',
            ],
        ]);

        $this->assertSame(
            'PO-PERTAMA',
            $dokumen->no_po_pabrik,
            'Daftar dokumen & laporan lama membaca kolom dokumen — isi dari baris pertama.',
        );
        $this->assertSame('LOT-PERTAMA', $dokumen->lot_number);
    }
}
