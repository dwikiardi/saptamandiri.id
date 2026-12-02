<?php

namespace App\Support\Laporan;

/**
 * Filter yang dipakai seluruh laporan (Plan §4).
 *
 * `bulan` null = sepanjang tahun. `gudangId`/`marketingId` null = semua.
 */
final class FilterLaporan
{
    public function __construct(
        public readonly ?int $tahun = null,
        public readonly ?int $bulan = null,
        public readonly ?int $gudangId = null,
        public readonly ?int $marketingId = null,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function keArray(): array
    {
        return [
            'tahun' => $this->tahun,
            'bulan' => $this->bulan,
            'gudang_id' => $this->gudangId,
            'marketing_id' => $this->marketingId,
        ];
    }
}
