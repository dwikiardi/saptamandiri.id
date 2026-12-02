<?php

namespace App\Filament\Resources\BufferStocks\Pages;

use App\Filament\Resources\BufferStocks\BufferStockResource;
use Filament\Resources\Pages\ViewRecord;

/**
 * Halaman detail stok: dipakai untuk melihat RIWAYAT perubahan angka stok.
 *
 * Tanpa halaman ini, angka stok hanya bisa dilihat keadaannya sekarang, dan
 * pertanyaan "tadi 156 kok sekarang 145" tidak punya tempat untuk dijawab.
 */
class ViewBufferStock extends ViewRecord
{
    protected static string $resource = BufferStockResource::class;

    public function getTitle(): string
    {
        return 'Riwayat Stok — '.$this->record->label();
    }
}
