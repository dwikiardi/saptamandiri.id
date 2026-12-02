<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

enum TimMarketing: string implements HasLabel
{
    case Barat = 'Barat';
    case Timur = 'Timur';
    case Tengah = 'Tengah';

    public function getLabel(): string
    {
        return $this->value;
    }
}
