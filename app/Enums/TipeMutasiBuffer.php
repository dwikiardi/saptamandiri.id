<?php

namespace App\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;

/**
 * Jenis perubahan stok buffer — jejak audit di `buffer_stock_movements`.
 *
 * Dipisah dari TipeMutasi (yang mencatat perpindahan UNIT berkode GB), karena
 * keduanya menjawab pertanyaan berbeda:
 * - TipeMutasi         → "unit GB-00021 ini dari mana dan ke mana"
 * - TipeMutasiBuffer   → "angka stok buffer kenapa berubah"
 *
 * Penyesuaian disediakan terpisah dari Masuk/Keluar supaya koreksi salah input
 * tidak menyamar sebagai barang masuk dari pabrik. Laporan stok masuk jadi
 * tetap bersih dari angka koreksi.
 */
enum TipeMutasiBuffer: string implements HasColor, HasLabel
{
    case Masuk = 'masuk';
    case Keluar = 'keluar';
    case Penyesuaian = 'penyesuaian';

    public function getLabel(): string
    {
        return match ($this) {
            self::Masuk => 'Stok Masuk',
            self::Keluar => 'Diambil ke Siap Edar',
            self::Penyesuaian => 'Penyesuaian / Koreksi',
        };
    }

    public function getColor(): string
    {
        return match ($this) {
            self::Masuk => 'success',
            self::Keluar => 'warning',
            self::Penyesuaian => 'gray',
        };
    }
}
