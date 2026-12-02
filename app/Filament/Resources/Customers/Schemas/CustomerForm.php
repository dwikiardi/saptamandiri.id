<?php

namespace App\Filament\Resources\Customers\Schemas;

use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class CustomerForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Data PT / RS')
                    ->schema([
                        /**
                         * TextInput + datalist (bukan Select) supaya nilai sumber yang
                         * belum baku tetap bisa dibetulkan admin tanpa terkunci opsi.
                         */
                        TextInput::make('badan_usaha')
                            ->label('Badan Usaha')
                            ->datalist(['PT', 'CV', 'Yayasan', 'Perseroan Lainnya'])
                            ->maxLength(255)
                            ->placeholder('PT / CV / Yayasan'),
                        TextInput::make('nama')
                            ->label('Nama PT / RS')
                            ->required()
                            ->maxLength(255),
                        TextInput::make('npwp')
                            ->label('NPWP')
                            ->maxLength(32)
                            ->placeholder('16 digit'),
                        Toggle::make('aktif')
                            ->label('Aktif')
                            ->default(true),
                    ])
                    ->columns(2),
            ]);
    }
}
