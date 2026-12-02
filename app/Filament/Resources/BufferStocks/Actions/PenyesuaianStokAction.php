<?php

namespace App\Filament\Resources\BufferStocks\Actions;

use App\Filament\Resources\BufferStocks\BufferStockResource;
use App\Models\BufferStock;
use App\Support\PengambilanBuffer;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Support\Icons\Heroicon;

/**
 * Setel stok ke angka hasil hitung ulang gudang.
 *
 * Sengaja TERPISAH dari "Stok Masuk". Kalau koreksi salah-input memakai tombol
 * yang sama dengan penerimaan barang, laporan "stok masuk dari pabrik" jadi
 * memuat angka yang tidak pernah datang — dan itu angka yang dipakai untuk
 * mencocokkan kiriman pabrik.
 */
final class PenyesuaianStokAction
{
    public static function make(): Action
    {
        return Action::make('penyesuaianStok')
            ->label('Penyesuaian')
            ->icon(Heroicon::OutlinedArrowsRightLeft)
            ->color('gray')
            ->modalHeading(fn (BufferStock $record): string => 'Penyesuaian Stok — '.$record->label())
            ->modalDescription(fn (BufferStock $record): string => 'Stok di database sekarang '.$record->qty.' pcs. Isi angka HASIL HITUNG ULANG, bukan selisihnya.')
            ->modalSubmitActionLabel('Simpan Penyesuaian')
            ->fillForm(fn (BufferStock $record): array => [
                'qty_baru' => $record->qty,
                'tanggal' => now(),
            ])
            ->schema([
                TextInput::make('qty_baru')
                    ->label('Stok Menurut Hitung Ulang (pcs)')
                    ->numeric()
                    ->required()
                    ->minValue(0)
                    ->autofocus(),
                DatePicker::make('tanggal')
                    ->label('Tanggal')
                    ->native(false)
                    ->displayFormat('d/m/Y')
                    ->default(now())
                    ->required(),
                Textarea::make('catatan')
                    ->label('Alasan Penyesuaian')
                    ->rows(2)
                    ->required()
                    ->placeholder('mis. hasil stock opname 26/09'),
            ])
            ->visible(fn (): bool => BufferStockResource::bolehUbahStok())
            ->action(function (BufferStock $record, array $data): void {
                PengambilanBuffer::sesuaikan(
                    (int) $record->id,
                    (int) $data['qty_baru'],
                    [
                        'tanggal' => $data['tanggal'],
                        'catatan' => $data['catatan'],
                    ],
                );
            })
            ->successNotificationTitle('Stok buffer disesuaikan');
    }
}
