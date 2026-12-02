<?php

namespace App\Support;

use App\Models\Setting;

/**
 * Kurs USD → IDR. Kurs dipakai hanya untuk nilai setara Rupiah; harga USD
 * langsung dari pabrik disimpan tersendiri, bukan dihitung dari Rupiah.
 */
class KursDolar
{
    public const KURS_DEFAULT = 15000;

    public static function kurs(): float
    {
        $kurs = Setting::angka(Setting::KURS_USD_IDR, self::KURS_DEFAULT);

        return $kurs > 0 ? $kurs : self::KURS_DEFAULT;
    }

    public static function formatUsd(float $nilaiRupiah): string
    {
        return '$ '.number_format($nilaiRupiah / self::kurs(), 2, '.', ',');
    }

    public static function dariRupiah(float $rupiah): float
    {
        return $rupiah / self::kurs();
    }

    public static function keRupiah(float $usd): float
    {
        return $usd * self::kurs();
    }
}
