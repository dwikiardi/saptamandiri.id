<?php

namespace App\Filament\Resources\Setorans\Schemas;

use Filament\Forms\Components\FileUpload;
use Filament\Schemas\Components\Section;

class SetoranTerimaForm
{
    /**
     * @return array<int, mixed>
     */
    public static function components(): array
    {
        return [
            Section::make('Bukti Transfer')
                ->schema([
                    FileUpload::make('bukti_transfer')
                        ->label('Bukti Transfer Sales')
                        ->disk('public')
                        ->directory('transfer-bukti')
                        ->acceptedFileTypes(['image/jpeg', 'image/png', 'image/webp', 'application/pdf'])
                        ->maxSize(5120)
                        ->required()
                        ->columnSpanFull(),
                ]),
        ];
    }
}
