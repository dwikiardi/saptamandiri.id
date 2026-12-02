<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum GudangTipe: string implements HasLabel
{
    case Buffer = 'buffer';
    case SiapEdar = 'siap_edar';

    public function getLabel(): string
    {
        return match ($this) {
            self::Buffer => 'Buffer Stock',
            self::SiapEdar => 'Siap Edar',
        };
    }
}
