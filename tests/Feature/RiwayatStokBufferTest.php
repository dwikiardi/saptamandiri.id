<?php

namespace Tests\Feature;

use App\Enums\TipeMutasiBuffer;
use App\Filament\Resources\BufferStocks\Actions\RiwayatStokAction;
use App\Models\BufferStockMovement;
use Illuminate\Support\Collection;
use Tests\TestCase;

class RiwayatStokBufferTest extends TestCase
{
    public function test_tabel_mengikuti_delapan_kolom_excel_dan_keadaan_kosong(): void
    {
        $html = view('filament.buffer-stocks.riwayat-stok', [
            'baris' => new Collection(),
        ])->render();

        foreach ([
            'Tanggal',
            'Masuk/Keluar',
            'Nomor barang Masuk/Keluar',
            'perubahan',
            'sebelum',
            'sesudah',
            'petugas',
            'catatan',
            'Belum ada perubahan stok yang tercatat.',
        ] as $label) {
            $this->assertStringContainsString($label, $html);
        }
    }

    public function test_perubahan_menunjukkan_tanda_masuk_dan_keluar(): void
    {
        $masuk = new BufferStockMovement([
            'tipe' => TipeMutasiBuffer::Masuk,
            'qty' => 7,
            'qty_sebelum' => 3,
            'qty_sesudah' => 10,
        ]);

        $keluar = new BufferStockMovement([
            'tipe' => TipeMutasiBuffer::Keluar,
            'qty' => 4,
            'qty_sebelum' => 10,
            'qty_sesudah' => 6,
        ]);

        $this->assertSame('Masuk', RiwayatStokAction::arah($masuk));
        $this->assertSame('+7', RiwayatStokAction::perubahan($masuk));
        $this->assertSame('Keluar', RiwayatStokAction::arah($keluar));
        $this->assertSame('−4', RiwayatStokAction::perubahan($keluar));
    }
}
