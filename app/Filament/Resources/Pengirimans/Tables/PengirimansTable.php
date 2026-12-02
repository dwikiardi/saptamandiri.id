<?php

namespace App\Filament\Resources\Pengirimans\Tables;

use App\Enums\StatusPengiriman;
use App\Models\Pengiriman;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class PengirimansTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->poll('30s')
            ->defaultSort('tanggal', 'desc')
            ->columns([
                TextColumn::make('no')
                    ->label('No. Pengiriman')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->copyable(),
                TextColumn::make('status')
                    ->label('Status')
                    ->badge()
                    ->sortable(),
                TextColumn::make('tanggal')
                    ->label('Tanggal')
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('gudang.nama')
                    ->label('Gudang Asal')
                    ->badge()
                    ->color('gray')
                    ->sortable(),
                TextColumn::make('customer.nama')
                    ->label('Client / RS')
                    ->searchable()
                    ->placeholder('—'),
                TextColumn::make('totalDikirim')
                    ->label('Jumlah Unit')
                    // totalDikirim() itu metode biasa, bukan relasi. Tanpa
                    // state(), Eloquent mencoba me-resolve-nya sebagai relasi
                    // (method ada di model) dan melempar 500.
                    ->state(fn (Pengiriman $record): int => $record->totalDikirim())
                    ->alignCenter()
                    ->weight('bold'),
                TextColumn::make('totalLaku')
                    ->label('Laku')
                    ->state(fn (Pengiriman $record): int => $record->totalLaku())
                    ->alignCenter()
                    ->color('success')
                    ->weight('bold'),
                TextColumn::make('pencatat.name')
                    ->label('Dicatat Oleh')
                    ->placeholder('—')
                    ->toggleable(isToggledHiddenByDefault: true),
                TextColumn::make('created_at')
                    ->label('Dibuat')
                    ->dateTime('d/m/Y H:i')
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('status')
                    ->label('Status')
                    ->options(StatusPengiriman::class),
            ]);
    }
}
