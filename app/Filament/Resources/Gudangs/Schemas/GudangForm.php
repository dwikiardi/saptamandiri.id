<?php

namespace App\Filament\Resources\Gudangs\Schemas;

use App\Enums\GudangTipe;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class GudangForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Data Gudang')
                    ->schema([
                        TextInput::make('nama')
                            ->label('Nama Gudang')
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true),
                        TextInput::make('pic')
                            ->label('Penanggung Jawab')
                            ->maxLength(255),
                        TextInput::make('cabang')
                            ->label('Cabang / Daerah')
                            ->maxLength(255),
                        Select::make('tipe')
                            ->label('Tipe Gudang')
                            ->options(GudangTipe::class)
                            ->default(GudangTipe::SiapEdar->value)
                            ->required()
                            ->native(false),
                        Toggle::make('aktif')
                            ->label('Aktif')
                            ->default(true),
                    ])
                    ->columns(2),
            ]);
    }
}
