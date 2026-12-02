<?php

namespace App\Filament\Resources\Setorans\Schemas;

use App\Models\Marketing;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;

class SetoranForm
{
    public static function configure(Schema $schema): Schema
    {
        return $schema
            ->schema([
                Section::make('Tagihan Setoran Sales')
                    ->schema([
                        Select::make('marketing_id')
                            ->label('Sales (Marketing)')
                            ->options(fn () => Marketing::query()
                                ->where('aktif', true)
                                ->orderBy('nama')
                                ->pluck('nama', 'id')
                                ->all())
                            ->searchable()
                            ->required(),
                        DatePicker::make('periode_mulai')
                            ->label('Periode Mulai (Senin)')
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->required()
                            ->helperText('Minggu penjualan Senin–Jumat'),
                        DatePicker::make('periode_akhir')
                            ->label('Periode Akhir (Jumat)')
                            ->native(false)
                            ->displayFormat('d/m/Y')
                            ->required(),
                        Textarea::make('catatan')
                            ->label('Catatan')
                            ->rows(4)
                            ->columnSpanFull(),
                    ])
                    ->columns(2),
            ]);
    }
}
