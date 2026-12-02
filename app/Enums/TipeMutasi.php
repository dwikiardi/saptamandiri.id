<?php

namespace App\Enums;

use Filament\Support\Contracts\HasLabel;

/**
 * Jenis perpindahan unit — jejak audit di `stock_movements`.
 *
 * Saat ini hanya dua yang terisi otomatis. `Pindah` disiapkan untuk konsep
 * `buffer stock` yang klien sebut sebagai "tempat naruh barang transit lalu
 * jalan lagi" — begitu detailnya jelas, cukup pakai case ini tanpa migrasi.
 */
enum TipeMutasi: string implements HasLabel
{
    case Masuk = 'masuk';
    case Pindah = 'pindah';
    case KirimCabang = 'kirim_cabang';
    case Terjual = 'terjual';
    case Retur = 'retur';

    public function getLabel(): string
    {
        return match ($this) {
            self::Masuk => 'Barang Masuk',
            self::Pindah => 'Pindah / Transit (Buffer)',
            self::KirimCabang => 'Kirim ke Cabang',
            self::Terjual => 'Terjual',
            self::Retur => 'Retur',
        };
    }
}
