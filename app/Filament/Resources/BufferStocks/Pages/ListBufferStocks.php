<?php

namespace App\Filament\Resources\BufferStocks\Pages;

use App\Filament\Resources\BufferStocks\BufferStockResource;
use App\Filament\Resources\BufferStocks\Actions\BarangKeluarAction;
use App\Filament\Resources\BufferStocks\Actions\BarangMasukAction;
use App\Filament\Resources\BufferStocks\Actions\RiwayatStokAction;
use Filament\Resources\Pages\ListRecords;

class ListBufferStocks extends ListRecords
{
    protected static string $resource = BufferStockResource::class;

    protected static ?string $title = 'Gudang Buffer Stock';

    /**
     * Tiga tombol sesuai sheet Excel: "Barang Masuk" (stok baru dari pabrik),
     * "Barang Keluar" (pengambilan buffer ke gudang siap edar — dulu halaman
     * terpisah, sekarang modal di halaman ini), dan "Riwayat" (log perubahan
     * angka stok; kolomnya mengikuti sheet log inventori).
     */
    protected function getHeaderActions(): array
    {
        return [
            BarangMasukAction::make(),
            BarangKeluarAction::make(),
            RiwayatStokAction::make(),
        ];
    }
}
