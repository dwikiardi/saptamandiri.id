<?php

namespace App\Support;

use App\Models\BufferRequestSequence;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Nomor dokumen buffer: <awalan><urut>.<bulan>.<tahun>
 *
 * M = barang masuk; K = barang keluar. Seri M dan K masing-masing memiliki
 * counter tahunan tersendiri. Urutan minimal 2 digit; bulan & tahun 2 digit.
 * Counter reset ke 01 hanya saat tahun berganti.
 */
final class KodePengambilanBuffer
{
    public const AWALAN_MASUK = 'M';

    public const AWALAN_KELUAR = 'K';

    public static function buat(int $bulan, int $tahun, string $awalan = self::AWALAN_KELUAR): string
    {
        $kolom = $awalan === self::AWALAN_MASUK ? 'last_masuk' : 'last_keluar';

        return DB::transaction(function () use ($bulan, $tahun, $awalan, $kolom): string {
            // insertOrIgnore aman bila dua penyimpanan pertama berjalan
            // bersamaan; setelah barisnya ada, SELECT ... FOR UPDATE serialkan
            // semua alokasi nomor.
            $now = now();
            DB::table('buffer_request_sequences')->insertOrIgnore([
                'id' => 1,
                'tahun' => $tahun,
                'last_keluar' => 0,
                'last_masuk' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $sequence = BufferRequestSequence::query()->lockForUpdate()->findOrFail(1);

            if ((int) $sequence->tahun !== $tahun) {
                $sequence->tahun = $tahun;
                $sequence->last_keluar = 0;
                $sequence->last_masuk = 0;
            }

            $sequence->{$kolom} = (int) $sequence->{$kolom} + 1;
            $sequence->save();

            return self::format((int) $sequence->{$kolom}, $bulan, $tahun, $awalan);
        });
    }

    public static function format(int $urut, int $bulan, int $tahun, string $awalan = self::AWALAN_KELUAR): string
    {
        return sprintf(
            '%s%s.%02d.%02d',
            $awalan,
            str_pad((string) $urut, 2, '0', STR_PAD_LEFT),
            $bulan,
            $tahun % 100,
        );
    }

    public static function untukTanggal(string|Carbon $tanggal, string $awalan = self::AWALAN_KELUAR): string
    {
        $tanggal = $tanggal instanceof Carbon ? $tanggal : Carbon::parse($tanggal);

        return self::buat((int) $tanggal->format('n'), (int) $tanggal->format('Y'), $awalan);
    }
}
