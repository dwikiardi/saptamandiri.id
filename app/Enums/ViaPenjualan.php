<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Jalur penjualan (Plan §1.2). Menentukan blok rumus mana yang dipakai.
 */
enum ViaPenjualan: string implements HasColor, HasLabel
{
    case Regular = 'regular';
    case RS = 'rs';
    case Donasi = 'donasi';

    public function getLabel(): string
    {
        return match ($this) {
            self::Regular => 'Regular',
            self::RS => 'Rumah Sakit',
            self::Donasi => 'Donasi',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Regular => 'primary',
            self::RS => 'success',
            self::Donasi => 'gray',
        };
    }
}
