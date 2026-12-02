<?php

namespace App\Filament\Resources\Units\RelationManagers;

use App\Support\Rupiah;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;

/**
 * Jejak audit perpindahan unit (Plan §2).
 *
 * Read-only: barisnya ditulis otomatis oleh sistem (masuk / terjual), bukan
 * diketik user. Berguna saat ada sengketa "barang ini kapan masuk dan ke mana".
 */
class MutasiRelationManager extends RelationManager
{
    protected static string $relationship = 'mutasi';

    protected static ?string $title = 'Riwayat Perpindahan';

    protected static ?string $modelLabel = 'Perpindahan';

    public function table(Table $table): Table
    {
        return $table
            ->defaultSort('tanggal', 'desc')
            ->columns([
                TextColumn::make('tanggal')
                    ->label('Tanggal')
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('tipe')
                    ->label('Jenis')
                    ->badge(),
                TextColumn::make('gudangAsal.nama')
                    ->label('Dari')
                    ->placeholder('—'),
                TextColumn::make('gudangTujuan.nama')
                    ->label('Ke')
                    ->placeholder('—'),
                TextColumn::make('pencatat.name')
                    ->label('Dicatat oleh')
                    ->placeholder('—'),
                TextColumn::make('catatan')
                    ->label('Catatan')
                    ->wrap()
                    ->placeholder('—'),
            ])
            ->headerActions([])
            ->recordActions([]);
    }

    /**
     * Riwayat hanya untuk dilihat; tidak ada penambahan dari halaman ini.
     */
    public function isReadOnly(): bool
    {
        return true;
    }
}
