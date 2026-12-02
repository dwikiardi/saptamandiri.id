<?php

namespace App\Support\Laporan;

use Illuminate\Support\Collection;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Common\Entity\Style\Style;
use OpenSpout\Writer\XLSX\Options;
use OpenSpout\Writer\XLSX\Writer;

/**
 * Tulis laporan ke XLSX (Plan §4: tiap laporan punya tombol Export XLSX).
 *
 * Memakai openspout yang sudah terpasang (v4.32) — tanpa dependensi baru.
 * Struktur berkasnya sengaja mengikuti Excel klien: baris 1 judul, lalu header,
 * lalu data, dengan baris TOTAL di paling bawah.
 */
class PenulisXlsx
{
    /**
     * @param  array{judul: string, kolom: array<int, array<string, mixed>>, baris: Collection<int, array<string, mixed>>, catatan: ?string}  $laporan
     */
    public function tulis(array $laporan, string $path): void
    {
        $options = new Options;
        $writer = new Writer($options);
        $writer->openToFile($path);

        $judulStyle = (new Style)->setFontBold()->setFontSize(13);
        $headerStyle = (new Style)->setFontBold()->setBackgroundColor('E5E7EB');

        // Baris 1: judul laporan
        $writer->addRow(Row::fromValues([$laporan['judul']], $judulStyle));

        // Baris 2: keterangan (kalau ada)
        if (filled($laporan['catatan'] ?? null)) {
            $writer->addRow(Row::fromValues([$laporan['catatan']]));
        }

        // Header kolom
        $header = array_map(fn (array $k): string => (string) $k['label'], $laporan['kolom']);
        $writer->addRow(Row::fromValues($header, $headerStyle));

        // Data
        foreach ($laporan['baris'] as $baris) {
            $writer->addRow(Row::fromValues($this->barisKeNilai($laporan['kolom'], $baris)));
        }

        // Baris TOTAL
        $total = $this->hitungTotal($laporan['kolom'], $laporan['baris']);
        if ($total !== []) {
            $writer->addRow(Row::fromValues($total, (new Style)->setFontBold()->setBackgroundColor('F3F4F6')));
        }

        $writer->close();
    }

    /**
     * @param  array<int, array<string, mixed>>  $kolom
     * @param  array<string, mixed>  $baris
     * @return array<int, mixed>
     */
    private function barisKeNilai(array $kolom, array $baris): array
    {
        $keluar = [];

        foreach ($kolom as $k) {
            $nilai = $baris[$k['kunci']] ?? null;

            $keluar[] = match ($k['tipe']) {
                'rupiah', 'pcs' => is_numeric($nilai) ? (float) $nilai : null,
                'persen' => is_numeric($nilai) ? (float) $nilai : null,
                default => ($nilai === null || $nilai === '') ? '-' : (string) $nilai,
            };
        }

        return $keluar;
    }

    /**
     * Baris TOTAL: hanya kolom yang ditandai `total`, sisanya kosong.
     *
     * @param  array<int, array<string, mixed>>  $kolom
     * @param  Collection<int, array<string, mixed>>  $baris
     * @return array<int, mixed>
     */
    private function hitungTotal(array $kolom, Collection $baris): array
    {
        if ($baris->isEmpty()) {
            return [];
        }

        $keluar = [];
        $adaTotal = false;

        foreach ($kolom as $i => $k) {
            if (! ($k['total'] ?? false)) {
                $keluar[] = $i === 0 ? 'TOTAL' : null;

                continue;
            }

            $adaTotal = true;
            $keluar[] = (float) $baris->sum(
                fn ($b) => is_numeric($b[$k['kunci']] ?? null) ? $b[$k['kunci']] : 0
            );
        }

        return $adaTotal ? $keluar : [];
    }
}
