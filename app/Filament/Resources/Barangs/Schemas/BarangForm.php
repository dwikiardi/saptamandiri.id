<?php

namespace App\Filament\Resources\Barangs\Schemas;

use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class BarangForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Identitas Barang')
                    ->description('Harga jual dan varian diatur pada bagian "Varian Barang" di halaman ubah.')
                    ->schema([
                        TextInput::make('nama')
                            ->label('Nama Barang')
                            ->required()
                            ->maxLength(255)
                            ->unique(ignoreRecord: true)
                            ->columnSpanFull(),
                        TextInput::make('keterangan')
                            ->label('Keterangan')
                            ->maxLength(255)
                            ->columnSpanFull(),
                        TextInput::make('brand')
                            ->label('Brand')
                            ->maxLength(255),
                        Toggle::make('aktif')
                            ->label('Aktif')
                            ->default(true),
                    ])
                    ->columns(2),
                Section::make('Registrasi & Kepabeanan')
                    ->schema([
                        TextInput::make('no_reg_akl')
                            ->label('No. Registrasi AKL')
                            ->maxLength(255),
                        DatePicker::make('masa_berlaku')
                            ->label('Masa Berlaku AKL')
                            ->native(false)
                            ->displayFormat('d/m/Y'),
                        TextInput::make('hs_code')
                            ->label('HS Code (INSW)')
                            ->maxLength(255),
                    ])
                    ->columns(3),
            ]);
    }
}
