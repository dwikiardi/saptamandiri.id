<?php

namespace App\Filament\Resources\Marketings\Tables;

use App\Enums\TimMarketing;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class MarketingsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('nama')
            ->columns([
                TextColumn::make('nama')
                    ->label('Nama Marketing')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),
                TextColumn::make('tim')
                    ->label('Tim')
                    ->badge()
                    ->sortable(),
                TextColumn::make('area')
                    ->label('Area')
                    ->searchable()
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('users_count')
                    ->label('Pengguna')
                    ->badge()
                    ->color('gray')
                    ->toggleable(),
                IconColumn::make('aktif')
                    ->label('Aktif')
                    ->boolean(),
            ])
            ->filters([
                SelectFilter::make('tim')
                    ->label('Tim')
                    ->options(TimMarketing::class),
            ])
            ->recordActions([
                EditAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }
}
