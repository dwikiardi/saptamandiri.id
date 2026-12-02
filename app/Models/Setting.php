<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;

/**
 * Pengaturan tarif aplikasi (key-value).
 * Semua tarif bisa diubah dari panel tanpa deploy ulang.
 */
#[Fillable(['key', 'value'])]
class Setting extends Model
{
    public const PPN_PERSEN = 'ppn_persen';

    public const PERSEN_SETOR_SMI = 'persen_setor_smi';

    public const PERSEN_TIM_LEADER = 'persen_tim_leader';

    public const KURS_USD_IDR = 'kurs_usd_idr';

    /**
     * Nilai awal sesuai Excel (Plan §8: angka tidak diubah, hanya dibuat bisa diatur).
     *
     * @var array<string, string>
     */
    public const DEFAULTS = [
        self::PPN_PERSEN => '11',
        self::PERSEN_SETOR_SMI => '40',
        self::PERSEN_TIM_LEADER => '10',
        self::KURS_USD_IDR => '15000',
    ];

    private const CACHE_KEY = 'smi.settings';

    /**
     * Ambil semua pengaturan sebagai peta key => value.
     *
     * @return array<string, string>
     */
    public static function peta(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, function (): array {
            /** @var array<string, string> $peta */
            $peta = self::query()
                ->pluck('value', 'key')
                ->map(fn (mixed $nilai): string => (string) $nilai)
                ->all();

            return $peta;
        });
    }

    /**
     * Ambil satu pengaturan. Urutan: database -> $default -> DEFAULTS.
     */
    public static function get(string $key, ?string $default = null): ?string
    {
        return self::peta()[$key] ?? $default ?? self::DEFAULTS[$key] ?? null;
    }

    /**
     * Ambil pengaturan sebagai angka (untuk perhitungan).
     */
    public static function angka(string $key, ?float $default = null): float
    {
        $nilai = self::get($key);

        return $nilai === null ? (float) $default : (float) $nilai;
    }

    /**
     * Simpan satu pengaturan.
     */
    public static function set(string $key, string|int|float|null $value): void
    {
        self::updateOrCreate(
            ['key' => $key],
            ['value' => $value === null ? null : (string) $value],
        );

        Cache::forget(self::CACHE_KEY);
    }

    protected static function booted(): void
    {
        static::saved(fn (): bool => Cache::forget(self::CACHE_KEY));
        static::deleted(fn (): bool => Cache::forget(self::CACHE_KEY));
    }
}
