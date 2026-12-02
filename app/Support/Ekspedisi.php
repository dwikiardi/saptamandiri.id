<?php

namespace App\Support;

use App\Models\Ekspedisi as EkspedisiModel;
use App\Models\Gudang;
use App\Models\Unit;

/**
 * Daftar nama ekspedisi per daerah — sumber datanya tabel `ekspedisis`
 * (menu Data Referensi → Ekspedisi).
 *
 * Satu sumber kebenaran untuk dropdown di modal "Lengkapi Data Penjualan"
 * dan label di tabel, supaya nama yang bisa dipilih tidak pernah beda antar
 * layar. PETA di bawah hanya dipakai kalau tabelnya masih kosong.
 */
final class Ekspedisi
{
    /**
     * Cadangan kalau tabel ekspedisis belum berisi apa pun.
     *
     * @var array<string, list<string>>
     */
    public const PETA = [
        'jakarta' => ['arman', 'ahong', 'rio', 'rizky', 'yahya'],
        // HO = gudang pusat Jakarta di master.
        'ho' => ['arman', 'ahong', 'rio', 'rizky', 'yahya'],
        'tangerang' => ['heri'],
        'bandung' => ['rifal'],
        'jogja' => ['bima'],
        'surabaya' => ['rifqi'],
        'bali' => ['hamdan', 'dian'],
        // karawang, bogor, semarang, solo, malang: belum ada ekspedisi di master.
    ];

    /** @var list<EkspedisiModel>|null */
    private static ?array $cache = null;

    /**
     * Semua ekspedisi aktif, dikelompokkan per daerah.
     *
     * @return array<string, array<string, string>>
     */
    public static function opsiGrup(): array
    {
        $opsi = [];

        foreach (self::semua() as $e) {
            $grup = $e->gudang?->nama ? ucfirst($e->gudang->nama) : 'Semua Daerah';
            $opsi[$grup][$e->nama] = $e->nama;
        }

        return $opsi;
    }

    /**
     * Ekspedisi untuk satu daerah saja; kalau daerahnya tidak punya
     * ekspedisi, kembalikan semua (dikelompokkan) supaya admin tetap bisa
     * memilih daripada dropdown kosong.
     *
     * @return array<string, string|array<string, string>>
     */
    public static function opsiUntukDaerah(?string $daerah): array
    {
        $kunci = strtolower(trim((string) $daerah));
        $nama = [];

        foreach (self::semua() as $e) {
            if ($kunci !== '' && strtolower((string) $e->gudang?->nama) === $kunci) {
                $nama[] = $e->nama;
            }
        }

        if ($nama === []) {
            return self::opsiGrup();
        }

        return array_combine($nama, $nama);
    }

    /**
     * @return array<string, string|array<string, string>>
     */
    public static function opsiUntukUnit(int|string|null $unitId): array
    {
        if (blank($unitId)) {
            return self::opsiGrup();
        }

        $unit = Unit::query()->with('gudang')->find($unitId);

        return self::opsiUntukDaerah($unit?->gudang?->nama);
    }

    /**
     * Label tampilan: "arman (Jakarta)".
     */
    public static function label(?string $nama): ?string
    {
        if (blank($nama)) {
            return null;
        }

        $kunci = strtolower(trim($nama));

        foreach (self::semua() as $e) {
            if (strtolower($e->nama) === $kunci && $e->gudang?->nama) {
                return $e->nama.' ('.ucfirst($e->gudang->nama).')';
            }
        }

        return $nama;
    }

    /**
     * Baris ekspedisi aktif; jatuh ke PETA kalau tabel masih kosong.
     *
     * @return list<EkspedisiModel>
     */
    private static function semua(): array
    {
        if (self::$cache !== null) {
            return self::$cache;
        }

        $baris = EkspedisiModel::query()
            ->with('gudang')
            ->where('aktif', true)
            ->orderBy('nama')
            ->get()
            ->all();

        if ($baris !== []) {
            return self::$cache = $baris;
        }

        $cadangan = [];

        foreach (self::PETA as $daerah => $daftar) {
            $gudang = Gudang::query()->whereRaw('lower(nama) = ?', [$daerah])->first();

            foreach ($daftar as $nama) {
                $e = new EkspedisiModel(['nama' => $nama, 'aktif' => true]);
                $e->setRelation('gudang', $gudang);
                $cadangan[] = $e;
            }
        }

        return self::$cache = $cadangan;
    }
}