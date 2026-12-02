<?php

namespace App\Filament\Resources\BufferStocks\Actions;

use App\Models\BufferStockMovement;
use Filament\Actions\Action;
use Filament\Support\Icons\Heroicon;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;

/**
 * Riwayat Stok — tombol di atas tabel, sejajar dengan Barang Masuk / Barang
 * Keluar.
 *
 * Isinya SENGAJA mengikuti kolom sheet log inventori milik klien, urut apa
 * adanya: Tanggal, Masuk/Keluar, Nomor barang Masuk/Keluar, perubahan, sebelum,
 * sesudah, petugas, catatan. Tujuannya supaya staff yang biasa membaca sheet
 * tidak perlu belajar tata letak baru saat menjawab "angka stok kenapa berubah".
 *
 * Dibaca langsung dari `buffer_stock_movements` (tabel jejak audit), bukan
 * dihitung ulang dari stok terkini — baris riwayat harus bisa dipercaya
 * sendirian walau ada perubahan yang saling menutupi.
 */
final class RiwayatStokAction
{
    /**
     * Batas baris yang ditampilkan. Bukan paginasi: log ini dibaca untuk
     * menelusuri kejadian terakhir, bukan untuk ditelusuri sampai habis.
     */
    private const BATAS = 300;

    public static function make(): Action
    {
        return Action::make('riwayatStok')
            ->label('Riwayat')
            ->icon(Heroicon::OutlinedClock)
            ->color('gray')
            ->modalHeading('Riwayat Stok Buffer')
            ->modalDescription('Log perubahan angka stok — kolomnya sama dengan sheet Excel.')
            ->modalWidth('7xl')
            ->modalSubmitAction(false)
            ->modalCancelActionLabel('Tutup')
            ->modalContent(fn (): View => view('filament.buffer-stocks.riwayat-stok', [
                'baris' => static::baris(),
            ]));
    }

    /**
     * Baris riwayat terbaru lebih dulu. `id` dipakai sebagai pemecah seri karena
     * tanggal saja tidak cukup: beberapa perubahan bisa terjadi di hari yang sama.
     *
     * @return Collection<int, BufferStockMovement>
     */
    public static function baris(): Collection
    {
        return BufferStockMovement::query()
            ->with(['barang', 'varian', 'pencatat'])
            ->orderByDesc('tanggal')
            ->orderByDesc('id')
            ->limit(self::BATAS)
            ->get();
    }

    /**
     * Label kolom "Masuk/Keluar" — sama seperti dibaca di Excel.
     */
    public static function arah(BufferStockMovement $baris): string
    {
        return match ($baris->tipe) {
            \App\Enums\TipeMutasiBuffer::Masuk => 'Masuk',
            \App\Enums\TipeMutasiBuffer::Keluar => 'Keluar',
            \App\Enums\TipeMutasiBuffer::Penyesuaian => 'Penyesuaian',
        };
    }

    /**
     * Perubahan bertanda: masuk menambah (+), keluar mengurangi (−). Tanda
     * dihitung dari arah mutasinya, bukan dari selisih angka, supaya koreksi
     * yang kebetulan menaikkan stok tidak terbaca sebagai barang masuk.
     */
    public static function perubahan(BufferStockMovement $baris): string
    {
        return match ($baris->tipe) {
            \App\Enums\TipeMutasiBuffer::Masuk => '+'.$baris->qty,
            \App\Enums\TipeMutasiBuffer::Keluar => '−'.$baris->qty,
            \App\Enums\TipeMutasiBuffer::Penyesuaian => ($baris->qty_sesudah >= $baris->qty_sebelum ? '+' : '−').$baris->qty,
        };
    }
}
