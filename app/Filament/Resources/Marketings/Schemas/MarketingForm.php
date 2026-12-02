<?php

namespace App\Filament\Resources\Marketings\Schemas;

use App\Enums\TimMarketing;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class MarketingForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Data Marketing')
                    ->schema([
                        TextInput::make('nama')
                            ->label('Nama Marketing')
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true),
                        Select::make('tim')
                            ->label('Tim')
                            ->options(TimMarketing::class)
                            ->default(TimMarketing::Barat->value)
                            ->required()
                            ->native(false),
                        TextInput::make('area')
                            ->label('Area / Wilayah')
                            ->maxLength(255)
                            ->placeholder('Contoh: Denpasar, Badung'),
                        Toggle::make('aktif')
                            ->label('Aktif')
                            ->default(true),
                    ])
                    ->columns(2),
            ]);
    }
}
