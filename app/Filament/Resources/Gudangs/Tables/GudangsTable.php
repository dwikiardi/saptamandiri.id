<?php

namespace App\Filament\Resources\Gudangs\Tables;

use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Tables\Columns\IconColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;

class GudangsTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->defaultSort('nama')
            ->columns([
                TextColumn::make('nama')
                    ->label('Nama Gudang')
                    ->searchable()
                    ->sortable()
                    ->weight('bold'),
                TextColumn::make('pic')
                    ->label('Penanggung Jawab')
                    ->searchable()
                    ->placeholder('—'),
                TextColumn::make('cabang')
                    ->label('Cabang')
                    ->searchable()
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('tipe')
                    ->label('Tipe')
                    ->badge()
                    ->sortable(),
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
                SelectFilter::make('tipe')
                    ->label('Tipe Gudang'),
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
