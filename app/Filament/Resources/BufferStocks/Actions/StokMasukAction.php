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
 * Tambah stok buffer lewat baris yang sudah ada.
 *
 * Jalur ini untuk stok yang MENUMPUK di varian yang sudah pernah masuk — beda
 * dengan BarangMasukAction yang membuat baris baru. Keduanya memanggil
 * PengambilanBuffer yang sama, jadi riwayatnya tetap satu bentuk.
 */
final class StokMasukAction
{
    public static function make(): Action
    {
        return Action::make('stokMasuk')
            ->label('Stok Masuk')
            ->icon(Heroicon::OutlinedInboxStack)
            ->color('success')
            ->modalHeading(fn (BufferStock $record): string => 'Stok Masuk — '.$record->label())
            ->modalDescription(fn (BufferStock $record): string => 'Stok sekarang '.$record->qty.' pcs. Jumlah di bawah DITAMBAHKAN ke angka itu.')
            ->modalSubmitActionLabel('Tambah Stok')
            ->fillForm(fn (): array => ['tanggal' => now()])
            ->schema([
                TextInput::make('qty')
                    ->label('Jumlah Masuk (pcs)')
                    ->numeric()
                    ->required()
                    ->minValue(1)
                    ->autofocus(),
                DatePicker::make('tanggal')
                    ->label('Tanggal')
                    ->native(false)
                    ->displayFormat('d/m/Y')
                    ->default(now())
                    ->required(),
                TextInput::make('no_po_pabrik')
                    ->label('No. PO Pabrik')
                    ->maxLength(255),
                Textarea::make('catatan')
                    ->label('Catatan')
                    ->rows(2),
            ])
            ->visible(fn (): bool => BufferStockResource::bolehUbahStok())
            ->action(function (BufferStock $record, array $data): void {
                PengambilanBuffer::tambahStok(
                    (int) $record->gudang_id,
                    (int) $record->barang_varian_id,
                    (int) $data['qty'],
                    [
                        'tanggal' => $data['tanggal'],
                        'no_po_pabrik' => $data['no_po_pabrik'] ?? null,
                        'catatan' => filled($data['catatan'] ?? null)
                            ? $data['catatan']
                            : 'Stok masuk dari pabrik',
                    ],
                );
            })
            ->successNotificationTitle('Stok buffer bertambah');
    }
}
