<?php

namespace App\Support;

/**
 * Format angka Rupiah mengikuti tampilan Excel (tanpa desimal).
 * Pola sama seperti project tridatu (app/Support/Rupiah.php).
 */
final class Rupiah
{
    /**
     * "Rp 1.234.500"
     */
    public static function format(float|int|string|null $nilai, int $desimal = 0): string
    {
        return 'Rp '.number_format((float) $nilai, $desimal, ',', '.');
    }

    /**
     * Tanpa awalan "Rp": "1.234.500"
     */
    public static function angka(float|int|string|null $nilai, int $desimal = 0): string
    {
        return number_format((float) $nilai, $desimal, ',', '.');
    }
}
