<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Hasil per unit dalam satu pengiriman ekspedisi.
 *
 * Laku     → unit jadi Terjual (masuk alur penjualan & setoran sales).
 * Tidak Laku → unit kembali Ready di gudang siap edar.
 */
enum HasilPengiriman: string implements HasColor, HasLabel
{
    case Dikirim = 'dikirim';
    case Laku = 'laku';
    case TidakLaku = 'tidak_laku';
    case Dipinjam = 'dipinjam';

    public function getLabel(): string
    {
        return match ($this) {
            self::Dikirim => 'Dikirim',
            self::Laku => 'Laku',
            self::TidakLaku => 'Tidak Laku',
            self::Dipinjam => 'Masih Dipinjam',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Dikirim => 'info',
            self::Laku => 'success',
            self::TidakLaku => 'danger',
            self::Dipinjam => 'warning',
        };
    }
}
