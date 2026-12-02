<?php

namespace App\Support;

use App\Models\GbSequence;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Generator Kode GB (Plan §1.4).
 *
 * Format: GB-00001 (5 digit, zero-padded, naik monoton).
 *
 * Angka lama di Excel (GB-1234, GB-124, GB-986 …) tidak berurutan karena
 * berasal dari luar sistem, jadi tidak ada gunanya melanjutkan rentang itu —
 * sistem mulai dari 1.
 *
 * Pengambilan nomor WAJIB di dalam transaksi + lockForUpdate. Tanpa kunci itu,
 * dua staff gudang yang menyimpan bersamaan bisa mendapat nomor yang sama dan
 * tabrakan baru ketahuan saat unique index menolak simpan.
 */
final class KodeGb
{
    public const PREFIX = 'GB-';

    public const PANJANG = 5;

    /**
     * Ambil SATU nomor berikutnya dan naikkan counter.
     *
     * Harus dipanggil di dalam transaksi yang juga menyimpan unit-nya.
     */
    public static function berikutnya(): string
    {
        return self::rentang(1)['awal'];
    }

    /**
     * Pesan SEKALIANUS $jumlah nomor berurutan (untuk pengambilan buffer yang
     * melahirkan banyak unit dalam satu kali simpan).
     *
     * Kenapa harus sekali pesan, bukan memanggil berikutnya() berkali-kali:
     * setiap panggilan berikutnya() membuka transaksi + lock sendiri. Sepuluh
     * unit berarti sepuluh kali kunci dilepas-pasang, dan di sela-sela itu
     * penyimpanan lain bisa menyelipkan nomornya — hasilnya rentang Kode GB
     * yang tercatat di dokumen pengambilan jadi tidak berurutan, padahal admin
     * membacanya sebagai blok. Satu lock untuk seluruh rentang membuat isi blok
     * itu utuh.
     *
     * Menerima SATU transaksi luar (tidak membuka transaksi sendiri) kalau
     * sudah ada transaksi berjalan, sehingga rollback pengambilan juga
     * mengembalikan nomornya.
     *
     * @return array{nomor_awal: int, nomor_akhir: int, awal: string, akhir: string, jumlah: int}
     */
    public static function rentang(int $jumlah): array
    {
        if ($jumlah < 1) {
            throw new InvalidArgumentException('Rentang Kode GB minimal 1 nomor.');
        }

        return DB::transaction(function () use ($jumlah): array {
            // insertOrIgnore lewat query builder, BUKAN GbSequence::firstOrCreate:
            // mass-assign filter model membuang `id`, sehingga firstOrCreate
            // tidak pernah menemukan baris 1 dan malah menambah baris baru
            // (auto-increment) dengan last_number 0 — setiap panggilan kembali
            // ke GB-00001 dan unit kedua menabrak unique index kode_gb.
            // Barisnya dibuat dengan id eksplisit lewat builder supaya filter
            // fillable tidak berlaku.
            $now = now();
            DB::table('gb_sequences')->insertOrIgnore([
                'id' => 1,
                'last_number' => 0,
                'created_at' => $now,
                'updated_at' => $now,
            ]);

            $sequence = GbSequence::query()
                ->lockForUpdate()
                ->findOrFail(1);

            $nomorAwal = $sequence->last_number + 1;

            $sequence->last_number = $sequence->last_number + $jumlah;
            $sequence->save();

            $nomorAkhir = $sequence->last_number;

            return [
                'nomor_awal' => $nomorAwal,
                'nomor_akhir' => $nomorAkhir,
                'awal' => self::format($nomorAwal),
                'akhir' => self::format($nomorAkhir),
                'jumlah' => $jumlah,
            ];
        });
    }

    public static function format(int $nomor): string
    {
        return self::PREFIX.str_pad((string) $nomor, self::PANJANG, '0', STR_PAD_LEFT);
    }

    /**
     * Nomor tertinggi yang sudah dipakai — untuk ditampilkan di panel.
     */
    public static function terakhir(): int
    {
        return (int) (GbSequence::query()->find(1)?->last_number ?? 0);
    }
}
