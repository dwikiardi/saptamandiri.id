<?php

namespace App\Filament\Resources\TargetPenjualans\Schemas;

use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Schema;

class TargetPenjualanForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('marketing_id')
                    ->relationship('marketing', 'id')
                    ->required(),
                TextInput::make('tahun')
                    ->required()
                    ->numeric(),
                TextInput::make('target_tahunan')
                    ->required()
                    ->numeric()
                    ->default(0),
                TextInput::make('target_bulanan')
                    ->numeric()
                    ->default(null),
                Toggle::make('aktif')
                    ->required(),
            ]);
    }
}
