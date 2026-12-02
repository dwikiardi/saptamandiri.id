<?php

namespace App\Filament\Resources\BufferStocks\RelationManagers;

use App\Models\BufferStockMovement;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Riwayat perubahan stok satu varian (Plan §2).
 *
 * Read-only: barisnya ditulis PengambilanBuffer, bukan diketik user. Ini tempat
 * menjawab "angka stok kenapa berubah" tanpa harus membuka database.
 */
class RiwayatStokRelationManager extends RelationManager
{
    protected static string $relationship = 'movements';

    protected static ?string $title = 'Riwayat Stok';

    protected static ?string $modelLabel = 'Perubahan Stok';

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('id', 'desc')
            ->columns([
                TextColumn::make('tanggal')
                    ->label('Tanggal')
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('tipe')
                    ->label('Jenis')
                    ->badge(),
                TextColumn::make('perubahan')
                    ->label('Perubahan')
                    ->state(fn (BufferStockMovement $record): string => ($record->qty_sesudah >= $record->qty_sebelum ? '+' : '−').$record->qty)
                    ->alignEnd()
                    ->weight('bold')
                    ->color(fn (BufferStockMovement $record): string => $record->qty_sesudah >= $record->qty_sebelum ? 'success' : 'danger'),
                TextColumn::make('qty_sebelum')
                    ->label('Sebelum')
                    ->numeric()
                    ->alignEnd(),
                TextColumn::make('qty_sesudah')
                    ->label('Sesudah')
                    ->numeric()
                    ->alignEnd()
                    ->weight('bold'),
                TextColumn::make('kode_gb')
                    ->label('Kode GB')
                    ->state(fn (BufferStockMovement $record): string => $record->kode_gb_awal === $record->kode_gb_akhir || blank($record->kode_gb_akhir)
                        ? (string) ($record->kode_gb_awal ?? '—')
                        : $record->kode_gb_awal.' – '.$record->kode_gb_akhir)
                    ->placeholder('—'),
                TextColumn::make('no_dokumen')
                    ->label('No. Dokumen')
                    ->badge()
                    ->color('info')
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('no_po_pabrik')
                    ->label('No. PO')
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('pencatat.name')
                    ->label('Dicatat oleh')
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('catatan')
                    ->label('Catatan')
                    ->wrap()
                    ->placeholder('—'),
            ])
            ->headerActions([])
            ->recordActions([]);
    }

    public function isReadOnly(): bool
    {
        return true;
    }
}
