<?php

namespace App\Filament\Resources\Setorans\Tables;

use App\Enums\StatusSetoran;
use App\Filament\Resources\Setorans\Pages\ViewSetoran;
use App\Support\Rupiah;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

/**
 * Antrean verifikasi admin/finance: SATU baris = SATU transfer (satu ID).
 * GB-nya tidak muncul di sini — dibuka di halaman detail dokumen.
 */
class SetoransTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->poll('30s')
            ->defaultSort('created_at', 'desc')
            ->defaultGroup('status')
            ->columns([
                TextColumn::make('no')
                    ->label('ID Transaksi')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->copyable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->sortable(),
                TextColumn::make('marketing.nama')
                    ->label('Sales')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('tgl_setor')
                    ->label('Tgl Transfer')
                    ->date('d/m/Y')
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('jumlah_gb')
                    ->label('Jumlah GB')
                    ->alignCenter()
                    ->weight('bold'),
                TextColumn::make('total')
                    ->label('Total Transfer')
                    ->formatStateUsing(fn ($state) => Rupiah::format($state))
                    ->alignEnd()
                    ->weight('bold')
                    ->sortable(),
            ])
            ->recordUrl(fn ($record): string => ViewSetoran::getUrl(['record' => $record]))
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(StatusSetoran::class),
                SelectFilter::make('marketing_id')
                    ->label('Sales')
                    ->relationship('marketing', 'nama'),
            ]);
    }
}
