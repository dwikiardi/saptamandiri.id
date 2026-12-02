<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Status dokumen pengiriman ekspedisi (kirim unit ke client).
 */
enum StatusPengiriman: string implements HasColor, HasLabel
{
    case Dikirim = 'dikirim';
    case Lapor = 'lapor';
    case Selesai = 'selesai';

    public function getLabel(): string
    {
        return match ($this) {
            self::Dikirim => 'Dikirim',
            self::Lapor => 'Menunggu Laporan',
            self::Selesai => 'Selesai',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Dikirim => 'info',
            self::Lapor => 'warning',
            self::Selesai => 'success',
        };
    }
}
