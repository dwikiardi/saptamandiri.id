<?php

namespace App\Filament\Resources\Ekspedisis\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class EkspedisiForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Data Ekspedisi')
                    ->schema([
                        TextInput::make('nama')
                            ->label('Nama Ekspedisi')
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true),
                        Select::make('gudang_id')
                            ->label('Daerah / Gudang')
                            ->relationship('gudang', 'nama')
                            ->searchable()
                            ->preload()
                            ->helperText('Kosongkan kalau ekspedisi melayani semua daerah.'),
                        Toggle::make('aktif')
                            ->label('Aktif')
                            ->default(true),
                    ])
                    ->columns(2),
            ]);
    }
}