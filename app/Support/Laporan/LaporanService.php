<?php

namespace App\Support\Laporan;

use App\Models\Marketing;
use App\Models\Setting;
use App\Models\Target;
use App\Models\Unit;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Semua agregasi laporan (Plan §4).
 *
 * Dua aturan yang dipegang di seluruh kelas ini:
 *
 * 1. **Laporan tidak disimpan sebagai tabel.** Selalu query agregat dari
 *    `units`, supaya angka laporan tidak pernah menyimpang dari ledger.
 * 2. **Harga memakai snapshot milik unit**, bukan harga master saat ini —
 *    kalau harga master diubah besok, laporan bulan lalu tidak ikut berubah.
 *
 * Definisi yang dipakai seragam:
 * - **terjual**   = `via` terisi (regular / rs / donasi)
 * - **tersetor**  = `tgl_transfer_ke_smi` terisi
 * - **piutang**   = terjual TAPI belum transfer
 * - **siap edar** = `status` = ready
 *
 * Piutang memakai `price_list` (harga jual ke pelanggan) dan `profit_smi`
 * sebagai nilai profit — sudah dicocokkan dengan sheet `Laporan Barang Piutang`
 * (angga 2.515.250 = 1.145.250 + 1.370.000; deni 905.000).
 */
class LaporanService
{
    public const NAMA_BULAN = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
        5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
        9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    public const SINGKAT_BULAN = [
        1 => 'jan', 2 => 'feb', 3 => 'mar', 4 => 'apr', 5 => 'may', 6 => 'jun',
        7 => 'jul', 8 => 'aug', 9 => 'sep', 10 => 'oct', 11 => 'nov', 12 => 'dec',
    ];

    /** Tahun paling awal di sheet `Sales Marketing Tahun ke Tahun`. */
    public const TAHUN_AWAL = 2019;

    // -----------------------------------------------------------------
    // A. Laporan stok
    // -----------------------------------------------------------------

    /**
     * Total aset per gudang — hanya yang masih siap edar (Plan §4,
     * sheet `total aset gudang siap edar`).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function totalAsetPerGudang(FilterLaporan $f): Collection
    {
        $q = Unit::query()
            ->join('gudangs', 'gudangs.id', '=', 'units.gudang_id')
            ->where('units.status', 'ready')
            ->selectRaw('gudangs.nama as gudang')
            ->selectRaw('COUNT(*) as pcs')
            ->selectRaw('COALESCE(SUM(units.price_list), 0) as price_list')
            ->selectRaw('COALESCE(SUM(units.setor_smi), 0) as setor_smi')
            ->selectRaw('COALESCE(SUM(units.harga_pokok), 0) as harga_pokok')
            ->selectRaw('COALESCE(SUM(units.profit_smi), 0) as profit_smi')
            ->groupBy('gudangs.nama')
            ->orderBy('gudangs.nama');

        if ($f->gudangId !== null) {
            $q->where('units.gudang_id', $f->gudangId);
        }

        return $q->get()->map(fn ($r): array => [
            'gudang' => $r->gudang,
            'pcs' => (int) $r->pcs,
            'price_list' => (float) $r->price_list,
            'setor_smi' => (float) $r->setor_smi,
            'harga_pokok' => (float) $r->harga_pokok,
            'profit_smi' => (float) $r->profit_smi,
        ]);
    }

    /**
     * Kartu stok per barang: masuk − keluar = stok akhir (Plan §4,
     * sheet `total jumlah Aset buffer stock`).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function kartuStok(FilterLaporan $f): Collection
    {
        $q = Unit::query()
            ->join('barangs', 'barangs.id', '=', 'units.barang_id')
            ->selectRaw('barangs.nama as barang')
            ->selectRaw('COUNT(*) as masuk')
            ->selectRaw('SUM(CASE WHEN units.via IS NOT NULL THEN 1 ELSE 0 END) as keluar')
            ->selectRaw('SUM(CASE WHEN units.via IS NULL THEN 1 ELSE 0 END) as stok_akhir')
            ->selectRaw('COALESCE(SUM(CASE WHEN units.via IS NULL THEN units.price_list ELSE 0 END), 0) as nilai_price_list')
            ->selectRaw('COALESCE(SUM(CASE WHEN units.via IS NULL THEN units.setor_smi ELSE 0 END), 0) as nilai_setor')
            ->selectRaw('COALESCE(SUM(CASE WHEN units.via IS NULL THEN units.harga_pokok ELSE 0 END), 0) as nilai_hpp')
            ->selectRaw('COALESCE(SUM(CASE WHEN units.via IS NULL THEN units.profit_smi ELSE 0 END), 0) as potensi_profit')
            ->groupBy('barangs.nama')
            ->orderBy('barangs.nama');

        $this->terapkanGudang($q, $f);

        return $q->get()->map(fn ($r): array => [
            'barang' => $r->barang,
            'masuk' => (int) $r->masuk,
            'keluar' => (int) $r->keluar,
            'stok_akhir' => (int) $r->stok_akhir,
            'nilai_price_list' => (float) $r->nilai_price_list,
            'nilai_setor' => (float) $r->nilai_setor,
            'nilai_hpp' => (float) $r->nilai_hpp,
            'potensi_profit' => (float) $r->potensi_profit,
        ]);
    }

    /**
     * Barang terjual per kode varian × size × bulan (Plan §4,
     * sheet `Lap barang terjual pcs`).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function barangTerjual(FilterLaporan $f): Collection
    {
        $bulanPcs = '';
        for ($b = 1; $b <= 12; $b++) {
            $bulanPcs .= ", COALESCE(SUM(CASE WHEN units.via IS NOT NULL AND {$this->sqlBulan('units.tgl_terjual')} = {$b}"
                . ($f->tahun !== null ? " AND {$this->sqlTahun('units.tgl_terjual')} = {$f->tahun}" : '')
                . ' THEN 1 ELSE 0 END), 0) as b'.$b;
        }

        $q = Unit::query()
            ->leftJoin('barang_varians', 'barang_varians.id', '=', 'units.barang_varian_id')
            ->selectRaw('COALESCE(barang_varians.kode_varian, "-") as kode_varian')
            ->selectRaw('COALESCE(barang_varians.nama_varian, "-") as nama_varian')
            ->selectRaw('COALESCE(units.rt_lt_univ, "-") as rt_lt_univ')
            ->selectRaw('COALESCE(units.size, "-") as size')
            ->selectRaw('SUM(CASE WHEN units.via IS NOT NULL THEN 1 ELSE 0 END) as total_pcs')
            ->selectRaw('COALESCE(SUM(CASE WHEN units.via IS NOT NULL THEN units.price_list ELSE 0 END), 0) as total_nilai')
            ->selectRaw('COALESCE(SUM(CASE WHEN units.via IS NOT NULL AND units.tgl_terjual IS NULL THEN 1 ELSE 0 END), 0) as tanpa_tgl')
            ->selectRaw(ltrim($bulanPcs, ', '))
            ->groupBy('barang_varians.kode_varian', 'barang_varians.nama_varian', 'units.rt_lt_univ', 'units.size')
            ->orderBy('barang_varians.kode_varian');

        $this->terapkanGudang($q, $f);
        $this->terapkanMarketing($q, $f);

        return $q->get()->map(function ($r): array {
            $baris = [
                'kode_varian' => $r->kode_varian,
                'nama_varian' => $r->nama_varian,
                'rt_lt_univ' => $r->rt_lt_univ,
                'size' => $r->size,
                'total_pcs' => (int) $r->total_pcs,
                'total_nilai' => (float) $r->total_nilai,
                'tanpa_tgl' => (int) $r->tanpa_tgl,
            ];

            foreach (self::SINGKAT_BULAN as $b => $nama) {
                $baris[$nama] = (int) $r->{'b'.$b};
            }

            return $baris;
        });
    }

    /**
     * Piutang per marketing (Plan §4, sheet `Laporan Barang Piutang`).
     *
     * Piutang = unit yang sudah terjual tapi transfernya belum masuk.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function piutang(FilterLaporan $f): Collection
    {
        $q = Unit::query()
            ->leftJoin('marketings', 'marketings.id', '=', 'units.marketing_id')
            ->whereNotNull('units.via')
            // Memakai `status_pembayaran`, bukan tanggal transfer. Alasannya
            // bukan pilihan gaya: enum StatusPembayaran di proyek ini sudah
            // menyatakan "Halaman Piutang = filter status ini". Dan memang ada
            // unit berstatus `sudah_transfer` yang tanggal transfernya kosong
            // (GB-124) — kalau piutang diukur dari tanggal, Rp 3.411.000 itu
            // salah ikut terhitung sebagai piutang. Excel: 13.203.000.
            ->where('units.status_pembayaran', 'blm_transfer')
            ->selectRaw('COALESCE(marketings.nama, "(tanpa marketing)") as marketing')
            ->selectRaw('COUNT(*) as pcs')
            ->selectRaw('COALESCE(SUM(CASE WHEN units.via = "regular" THEN units.price_list ELSE 0 END), 0) as piutang_regular')
            ->selectRaw('COALESCE(SUM(CASE WHEN units.via = "rs" THEN units.price_list ELSE 0 END), 0) as piutang_rs')
            ->selectRaw('COALESCE(SUM(units.price_list), 0) as total_piutang')
            ->selectRaw('COALESCE(SUM(units.profit_smi), 0) as piutang_profit')
            ->groupBy('marketings.nama')
            ->orderBy('marketings.nama');

        $this->terapkanMarketing($q, $f);

        // Sengaja TIDAK disaring periode: piutang adalah kondisi saat ini.
        // Menyaringnya dengan tanggal terjual membuat unit yang tanggalnya
        // kosong ikut terbuang — padahal uangnya masih belum masuk.

        return $q->get()->map(fn ($r): array => [
            'marketing' => $r->marketing,
            'pcs' => (int) $r->pcs,
            'piutang_regular' => (float) $r->piutang_regular,
            'piutang_rs' => (float) $r->piutang_rs,
            'total_piutang' => (float) $r->total_piutang,
            'piutang_profit' => (float) $r->piutang_profit,
        ]);
    }

    // -----------------------------------------------------------------
    // B. Laporan sales
    // -----------------------------------------------------------------

    /**
     * Matriks marketing × 12 bulan (Plan §4,
     * sheet `Laporan Penjualan Marketing`).
     *
     * Tiap bulan dipecah: Barang Terjual (Regular/RS/Total) dan
     * Barang Tersetor (Regular/RS/Total).
     *
     * **Barang Terjual dihitung dari `tgl_terjual`, Barang Tersetor dari
     * `tgl_transfer_ke_smi`** — bukan dari tanggal yang sama. Ini diambil dari
     * Excel: marketing `taryam` terjual Januari tapi tersetor Februari, dan
     * angkanya hanya cocok kalau dua kolom itu memakai tanggal berbeda.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function matriksMarketing(FilterLaporan $f): Collection
    {
        $kolom = '';
        for ($b = 1; $b <= 12; $b++) {
            $kolom .= ", COALESCE(SUM(CASE WHEN units.via IS NOT NULL AND {$this->sqlBulan('units.tgl_terjual')} = {$b} AND units.via = 'regular' THEN 1 ELSE 0 END), 0) as tj_reg_{$b}";
            $kolom .= ", COALESCE(SUM(CASE WHEN units.via IS NOT NULL AND {$this->sqlBulan('units.tgl_terjual')} = {$b} AND units.via = 'rs' THEN 1 ELSE 0 END), 0) as tj_rs_{$b}";
            $kolom .= ", COALESCE(SUM(CASE WHEN units.via IS NOT NULL AND {$this->sqlBulan('units.tgl_terjual')} = {$b} THEN 1 ELSE 0 END), 0) as tj_all_{$b}";
            $kolom .= ", COALESCE(SUM(CASE WHEN units.status_pembayaran = 'sudah_transfer' AND {$this->sqlBulan('units.tgl_transfer_ke_smi')} = {$b} AND units.via = 'regular' THEN 1 ELSE 0 END), 0) as ts_reg_{$b}";
            $kolom .= ", COALESCE(SUM(CASE WHEN units.status_pembayaran = 'sudah_transfer' AND {$this->sqlBulan('units.tgl_transfer_ke_smi')} = {$b} AND units.via = 'rs' THEN 1 ELSE 0 END), 0) as ts_rs_{$b}";
            $kolom .= ", COALESCE(SUM(CASE WHEN units.status_pembayaran = 'sudah_transfer' AND {$this->sqlBulan('units.tgl_transfer_ke_smi')} = {$b} THEN 1 ELSE 0 END), 0) as ts_all_{$b}";
        }

        // Unit terjual yang tanggalnya kosong (di Excel ada baris begini).
        // Dihitung terpisah supaya uangnya tidak hilang dari laporan.
        $kolom .= ", COALESCE(SUM(CASE WHEN units.via IS NOT NULL AND units.tgl_terjual IS NULL THEN 1 ELSE 0 END), 0) as tj_tanpa_tgl";
        $kolom .= ", COALESCE(SUM(CASE WHEN units.status_pembayaran = 'sudah_transfer' AND units.tgl_transfer_ke_smi IS NULL THEN 1 ELSE 0 END), 0) as ts_tanpa_tgl";

        $q = Unit::query()
            ->leftJoin('marketings', 'marketings.id', '=', 'units.marketing_id')
            ->selectRaw('COALESCE(marketings.nama, "(tanpa marketing)") as marketing')
            ->selectRaw(ltrim($kolom, ', '))
            ->groupBy('marketings.nama')
            ->orderBy('marketings.nama');

        $this->terapkanMarketing($q, $f);
        $this->terapkanTahun($q, $f);

        return $q->get()->map(function ($r): array {
            $baris = ['marketing' => $r->marketing];

            foreach (self::SINGKAT_BULAN as $b => $nama) {
                $baris["terjual_{$nama}_regular"] = (int) $r->{'tj_reg_'.$b};
                $baris["terjual_{$nama}_rs"] = (int) $r->{'tj_rs_'.$b};
                $baris["terjual_{$nama}_total"] = (int) $r->{'tj_all_'.$b};
                $baris["tersetor_{$nama}_regular"] = (int) $r->{'ts_reg_'.$b};
                $baris["tersetor_{$nama}_rs"] = (int) $r->{'ts_rs_'.$b};
                $baris["tersetor_{$nama}_total"] = (int) $r->{'ts_all_'.$b};
            }

            $baris['terjual_tanpa_tgl'] = (int) $r->tj_tanpa_tgl;
            $baris['tersetor_tanpa_tgl'] = (int) $r->ts_tanpa_tgl;

            return $baris;
        });
    }

    /**
     * Sales bulanan nasional per daerah × tim (Plan §4,
     * sheet `Sales Bulanan Nasional`).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function salesBulananNasional(FilterLaporan $f): Collection
    {
        // leftJoin, bukan join: unit terjual yang marketingnya belum diisi
        // (ada di Excel) tetap muncul sebagai "(tanpa daerah)", bukan hilang.
        $q = Unit::query()
            ->leftJoin('marketings', 'marketings.id', '=', 'units.marketing_id')
            ->whereNotNull('units.via')
            ->selectRaw('COALESCE(marketings.area, "(tanpa daerah)") as daerah')
            ->selectRaw('COALESCE(marketings.tim, "(tanpa tim)") as tim')
            ->selectRaw('COUNT(*) as pcs')
            ->selectRaw('COALESCE(SUM(units.price_list), 0) as total')
            ->selectRaw('COALESCE(SUM(units.profit_smi), 0) as profit')
            ->groupBy('marketings.area', 'marketings.tim')
            ->orderBy('marketings.area')
            ->orderBy('marketings.tim');

        $this->terapkanMarketing($q, $f);
        $this->terapkanPeriode($q, $f, 'units.tgl_terjual');

        return $q->get()->map(fn ($r): array => [
            'daerah' => $r->daerah,
            'tim' => $r->tim,
            'pcs' => (int) $r->pcs,
            'total' => (float) $r->total,
            'profit' => (float) $r->profit,
        ]);
    }

    /**
     * Sales per marketing bulan ke bulan (Plan §4,
     * sheet `Sales marketing bulan ke bulan`).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function salesBulananMarketing(FilterLaporan $f): Collection
    {
        $kolom = '';
        for ($b = 1; $b <= 12; $b++) {
            $kolom .= ", COALESCE(SUM(CASE WHEN {$this->sqlBulan('units.tgl_terjual')} = {$b} AND units.via = 'regular' THEN units.price_list ELSE 0 END), 0) as reg_{$b}";
            $kolom .= ", COALESCE(SUM(CASE WHEN {$this->sqlBulan('units.tgl_terjual')} = {$b} AND units.via = 'rs' THEN units.price_list ELSE 0 END), 0) as rs_{$b}";
        }

        $kolom .= ", COALESCE(SUM(CASE WHEN units.tgl_terjual IS NULL AND units.via = 'regular' THEN units.price_list ELSE 0 END), 0) as tt_reg";
        $kolom .= ", COALESCE(SUM(CASE WHEN units.tgl_terjual IS NULL AND units.via = 'rs' THEN units.price_list ELSE 0 END), 0) as tt_rs";

        $q = Unit::query()
            ->leftJoin('marketings', 'marketings.id', '=', 'units.marketing_id')
            ->whereNotNull('units.via')
            ->selectRaw('COALESCE(marketings.nama, "(tanpa marketing)") as marketing')
            ->selectRaw('COALESCE(SUM(units.price_list), 0) as total_setahun')
            ->selectRaw(ltrim($kolom, ', '))
            ->groupBy('marketings.nama')
            ->orderBy('marketings.nama');

        $this->terapkanMarketing($q, $f);
        $this->terapkanTahun($q, $f);

        $semua = $q->get();
        $grand = (float) $semua->sum('total_setahun');

        return $semua->map(function ($r) use ($grand): array {
            $baris = [
                'marketing' => $r->marketing,
                'total_setahun' => (float) $r->total_setahun,
                // Kontribusi % dihitung terhadap total seluruh marketing.
                'kontribusi_persen' => $grand > 0 ? round((float) $r->total_setahun / $grand * 100, 2) : null,
            ];

            foreach (self::SINGKAT_BULAN as $b => $nama) {
                $baris["{$nama}_regular"] = (float) $r->{'reg_'.$b};
                $baris["{$nama}_rs"] = (float) $r->{'rs_'.$b};
                $baris["{$nama}_total"] = (float) $r->{'reg_'.$b} + (float) $r->{'rs_'.$b};
            }

            $baris['tt_regular'] = (float) $r->tt_reg;
            $baris['tt_rs'] = (float) $r->tt_rs;
            $baris['tt_total'] = (float) $r->tt_reg + (float) $r->tt_rs;

            return $baris;
        });
    }

    /**
     * Sales tahunan nasional (Plan §4, sheet `Sales Tahunan Nasional`).
     *
     * Baris = tahun, kolom = 12 bulan + total + rata-rata/bulan + % naik
     * dibanding tahun sebelumnya.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function salesTahunanNasional(FilterLaporan $f): Collection
    {
        $q = Unit::query()
            ->whereNotNull('units.via')
            // COALESCE: unit tanpa tanggal jadi tahun 0 / bulan 0, supaya
            // nilainya tetap terhitung, tidak lenyap dari laporan.
            ->selectRaw('COALESCE('.$this->sqlTahun('units.tgl_terjual').', 0) as tahun')
            ->selectRaw('COALESCE('.$this->sqlBulan('units.tgl_terjual').', 0) as bulan')
            ->selectRaw('COALESCE(SUM(units.price_list), 0) as total')
            ->groupBy('tahun', 'bulan')
            ->orderBy('tahun');

        $this->terapkanGudang($q, $f);
        $this->terapkanMarketing($q, $f);

        // Pivot: tahun → [bulan => total]
        $pivot = [];
        foreach ($q->get() as $r) {
            $pivot[(int) $r->tahun][(int) $r->bulan] = (float) $r->total;
        }

        // Tahun 0 = unit tanpa tanggal. Dikeluarkan dari rentang tahun, kalau
        // tidak rentangnya mulai dari 0. Juga TIDAK boleh dipakai lewat
        // `max()` dengan argumen array — itu membuat perbandingan
        // `int <= array` selalu benar dan loop-nya tidak pernah berhenti.
        $tahunNyata = array_values(array_filter(array_keys($pivot), fn (int $t): bool => $t > 0));
        $tahunAwal = $tahunNyata !== [] ? min($tahunNyata) : self::TAHUN_AWAL;
        $tahunAkhir = max($tahunNyata !== [] ? max($tahunNyata) : (int) date('Y'), (int) date('Y'));

        $tanpaTahun = (float) array_sum($pivot[0] ?? []);

        $hasil = collect();
        $sebelumnya = null;

        for ($t = $tahunAwal; $t <= $tahunAkhir; $t++) {
            $baris = ['tahun' => $t];
            $total = 0.0;

            foreach (self::SINGKAT_BULAN as $b => $nama) {
                $nilai = $pivot[$t][$b] ?? 0.0;
                $baris[$nama] = $nilai;
                $total += $nilai;
            }

            $baris['total'] = $total;
            $baris['rata_rata'] = round($total / 12, 2);
            // Ditampilkan terpisah supaya uangnya tidak menguap dari laporan.
            $baris['tanpa_tahun'] = $tanpaTahun;
            $baris['naik_persen'] = ($sebelumnya !== null && $sebelumnya > 0)
                ? round(($total - $sebelumnya) / $sebelumnya * 100, 2)
                : null;

            $sebelumnya = $total;
            $hasil->push($baris);
        }

        return $hasil;
    }

    /**
     * Sales marketing tahun ke tahun (Plan §4,
     * sheet `Sales Marketing Tahun ke Tahun`).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function salesMarketingTahunKeTahun(FilterLaporan $f): Collection
    {
        $q = Unit::query()
            ->leftJoin('marketings', 'marketings.id', '=', 'units.marketing_id')
            ->whereNotNull('units.via')
            ->selectRaw('COALESCE(marketings.nama, "(tanpa marketing)") as marketing')
            ->selectRaw('COALESCE(marketings.area, "-") as area')
            ->selectRaw('COALESCE('.$this->sqlTahun('units.tgl_terjual').', 0) as tahun')
            ->selectRaw('COALESCE(SUM(units.price_list), 0) as total')
            ->groupBy('marketings.nama', 'marketings.area', 'tahun')
            ->orderBy('marketings.nama');

        $this->terapkanMarketing($q, $f);

        $data = $q->get();

        // Tahun 0 = unit tanpa tanggal, dibuang dari rentang tahun. Kalau ikut
        // masuk, rentangnya mulai dari tahun 0 dan laporan menghasilkan ribuan
        // kolom kosong.
        $tahunTersedia = $data->pluck('tahun')
            ->map(fn ($t) => (int) $t)
            ->filter(fn (int $t): bool => $t > 0)
            ->unique()
            ->sort()
            ->values();

        // Rentang tahun mengikuti PLAN: 2019 → tahun berjalan.
        $tahunAwal = $tahunTersedia->isNotEmpty() ? min($tahunTersedia->first(), self::TAHUN_AWAL) : self::TAHUN_AWAL;
        $tahunAkhir = max((int) date('Y'), $tahunTersedia->isNotEmpty() ? (int) $tahunTersedia->last() : 0);

        $kelompok = $data->groupBy('marketing');

        return $kelompok->map(function ($baris, $marketing) use ($tahunAwal, $tahunAkhir): array {
            $keluar = [
                'marketing' => $marketing,
                'area' => $baris->first()->area,
            ];

            $total = 0.0;
            for ($t = $tahunAwal; $t <= $tahunAkhir; $t++) {
                $nilai = (float) ($baris->firstWhere('tahun', $t)->total ?? 0);
                $keluar['th'.$t] = $nilai;
                $total += $nilai;
            }

            // Tahun 0 = unit terjual tanpa tanggal (ada di Excel).
            $keluar['tanpa_tahun'] = (float) ($baris->firstWhere('tahun', 0)->total ?? 0);
            $keluar['total'] = $total + $keluar['tanpa_tahun'];

            return $keluar;
        })->values();
    }

    // -----------------------------------------------------------------
    // C. Laporan detail & target
    // -----------------------------------------------------------------

    /**
     * Admin laporan sales bulanan — detail per unit terjual, blok Regular dan
     * blok RS terpisah (Plan §4, sheet `Admin Laporan Sales Bulanan`).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function adminSalesBulanan(FilterLaporan $f): Collection
    {
        $q = Unit::query()
            ->with(['barang:id,nama,brand', 'varian:id,kode_varian,nama_varian', 'marketing:id,nama,area', 'customer:id,nama'])
            ->whereNotNull('units.via')
            ->orderBy('units.tgl_terjual')
            ->orderBy('units.kode_gb');

        $this->terapkanGudang($q, $f);
        $this->terapkanMarketing($q, $f);
        $this->terapkanPeriode($q, $f, 'units.tgl_terjual');

        return $q->get()->map(fn (Unit $u): array => [
            'kode_gb' => $u->kode_gb,
            'nama_barang' => $u->varian?->nama_varian ?? $u->barang?->nama ?? '-',
            'kode_varian' => $u->varian?->kode_varian ?? '-',
            'rt_lt_univ' => $u->rt_lt_univ ?? '-',
            'size' => $u->size ?? '-',
            'brand' => $u->brand ?? '-',
            'marketing' => $u->marketing?->nama ?? '-',
            'area' => $u->marketing?->area ?? '-',
            'via' => $u->via?->value ?? '-',
            // Blok Regular
            'reg_tgl_terjual' => $u->tgl_terjual?->format('d/m/Y') ?? '-',
            'reg_price_list' => (float) $u->price_list,
            'reg_ppn' => (float) $u->nilai_ppn_11_reg,
            'reg_setor' => (float) $u->setor_smi,
            'reg_hpp' => (float) $u->harga_pokok,
            'reg_profit' => (float) $u->profit_smi,
            'reg_tim_leader' => (float) $u->tim_leader_reg,
            'reg_total_transfer' => (float) $u->total_ditransfer_reg,
            'reg_tgl_setor' => $u->tgl_transfer_ke_smi?->format('d/m/Y') ?? '-',
            // Blok RS
            'rs_tgl_terjual' => $u->tgl_terjual?->format('d/m/Y') ?? '-',
            'rs_customer' => $u->customer?->nama ?? '-',
            'rs_no_invoice' => $u->no_invoice ?? '-',
            'rs_nilai_invoice' => (float) $u->nilai_invoice,
            'rs_ppn' => (float) $u->nilai_ppn_11_rs,
            'rs_setor' => (float) $u->setor_smi,
            'rs_hpp' => (float) $u->harga_pokok,
            'rs_profit' => (float) $u->profit_smi,
            'rs_tim_leader' => (float) $u->tim_leader_rs,
            'rs_total_transfer' => (float) $u->total_ditransfer_rs,
            'rs_tgl_setor' => $u->tgl_transfer_ke_smi?->format('d/m/Y') ?? '-',
            // Donasi
            'donasi_ke' => $u->ke_dokter_siapa ?? '-',
            'donasi_dibayar' => (float) $u->harga_yang_dibayar,
            'status_pembayaran' => $u->status_pembayaran?->value ?? '-',
        ]);
    }

    /**
     * Laporan cabang Bali + kolom lokal (Plan §4, sheet `gudang bali,awan`).
     *
     * Kolom lokal (harga kejual, pasien, user+ fee, ekspedisi + fee, marketing
     * fee) diambil dari tabel `unit_cabang_details`. Di Excel, dari 6 unit Bali
     * hanya 1 yang kolom lokalnya terisi — laporan ini menampilkan "-" untuk
     * yang kosong, bukan 0.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function cabangBali(FilterLaporan $f): Collection
    {
        $q = Unit::query()
            ->leftJoin('unit_cabang_details as d', 'd.unit_id', '=', 'units.id')
            ->leftJoin('barang_varians', 'barang_varians.id', '=', 'units.barang_varian_id')
            ->leftJoin('marketings', 'marketings.id', '=', 'units.marketing_id')
            ->selectRaw('units.kode_gb')
            ->selectRaw('COALESCE(barang_varians.nama_varian, "-") as nama_barang')
            ->selectRaw('COALESCE(units.rt_lt_univ, "-") as rt_lt_univ')
            ->selectRaw('COALESCE(units.size, "-") as size')
            ->selectRaw('CASE WHEN units.via IS NULL THEN "blm terjual" ELSE "terjual" END as status_terjual')
            ->selectRaw('units.tgl_terjual')
            // Jangan COALESCE kolom enum: Eloquent akan mencoba cast "-" ke
            // enum ViaPenjualan dan melempar ValueError. Ambil mentah, ubah
            // jadi teks di PHP.
            ->selectRaw('units.via as via')
            ->selectRaw('units.status_pembayaran as status_pembayaran_raw')
            ->selectRaw('COALESCE(units.price_list, 0) as price_list')
            ->selectRaw('COALESCE(units.setor_smi, 0) as setor_smi')
            ->selectRaw('COALESCE(units.nilai_ppn_11_reg, 0) as ppn_reg')
            ->selectRaw('COALESCE(units.nilai_ppn_11_rs, 0) as ppn_rs')
            ->selectRaw('COALESCE(units.total_ditransfer_reg, 0) as total_reg')
            ->selectRaw('COALESCE(units.total_ditransfer_rs, 0) as total_rs')
            ->selectRaw('units.tgl_transfer_ke_smi')
            ->selectRaw('COALESCE(marketings.nama, "-") as marketing')
            ->selectRaw('d.harga_kejual, d.nama_pasien, d.nama_user, d.user_fee, d.ekspedisi, d.ekspedisi_fee, d.marketing_fee')
            ->orderBy('units.kode_gb');

        // Cakupan baris laporan ini:
        //  (a) unit yang gudangnya "bali" menurut data master, ATAU
        //  (b) unit yang punya catatan detail admin cabang (kolom lokal terisi).
        //
        // Kenapa pakai gabungan: di workbook klien ada dua versi yang saling
        // bertentangan. Sheet master (`laporan stock gudang & admin`) menempatkan
        // GB-3211 di `bali,awan`, tetapi sheet `gudang bali,awan` justru memuat 6
        // unit (GB-124, GB-986, GB-2096, GB-3209, GB-3213, GB-3215) yang menurut
        // master milik `jogja,taryam` — dan satu-satunya baris yang kolom lokalnya
        // terisi di sheet itu adalah GB-124 (unit jogja).
        //
        // Jadi kalau hanya memakai salah satu definisi, data asli klien pasti ada
        // yang hilang. Gabungan ini menampilkan keduanya dan tidak mengarang apa pun.
        $q->where(function (Builder $w): void {
            $w->whereIn('units.gudang_id', function ($sub): void {
                $sub->select('id')->from('gudangs')->where('nama', 'like', 'bali%');
            })->orWhereExists(function ($sub): void {
                $sub->select(DB::raw(1))
                    ->from('unit_cabang_details')
                    ->whereColumn('unit_cabang_details.unit_id', 'units.id');
            });
        });

        if ($f->gudangId !== null) {
            $q->where('units.gudang_id', $f->gudangId);
        }

        $this->terapkanPeriode($q, $f, 'units.tgl_terjual');

        return $q->get()->map(fn ($r): array => [
            'kode_gb' => $r->kode_gb,
            'nama_barang' => $r->nama_barang,
            'rt_lt_univ' => $r->rt_lt_univ,
            'size' => $r->size,
            'status_terjual' => $r->status_terjual,
            'tgl_terjual' => $r->tgl_terjual,
            'via' => $r->via instanceof \App\Enums\ViaPenjualan ? $r->via->value : ($r->via ?? '-'),
            'price_list' => (float) $r->price_list,
            'setor_smi' => (float) $r->setor_smi,
            'ppn_reg' => (float) $r->ppn_reg,
            'ppn_rs' => (float) $r->ppn_rs,
            'total_transfer' => ($r->via instanceof \App\Enums\ViaPenjualan ? $r->via->value : $r->via) === 'rs'
                ? (float) $r->total_rs
                : (float) $r->total_reg,
            'status_pembayaran' => $r->status_pembayaran_raw instanceof \App\Enums\StatusPembayaran
                ? $r->status_pembayaran_raw->value
                : ($r->status_pembayaran_raw ?? '-'),
            'tgl_transfer' => $r->tgl_transfer_ke_smi,
            'marketing' => $r->marketing,
            'harga_kejual' => $r->harga_kejual === null ? null : (float) $r->harga_kejual,
            'nama_pasien' => $r->nama_pasien,
            'nama_user' => $r->nama_user,
            'user_fee' => $r->user_fee === null ? null : (float) $r->user_fee,
            'ekspedisi' => $r->ekspedisi,
            'ekspedisi_fee' => $r->ekspedisi_fee === null ? null : (float) $r->ekspedisi_fee,
            'marketing_fee' => $r->marketing_fee === null ? null : (float) $r->marketing_fee,
        ]);
    }

    /**
     * Target vs realisasi (Plan §4, sheet `Sales minggu-bulan-tahun`).
     *
     * PENTING: di Excel, kolom target ada tapi seluruh nilainya kosong. Kalau
     * target belum diisi, persentase dikembalikan `null` dan tampil "-" —
     * BUKAN 0%, karena 0% berarti "gagal total", bukan "belum ada target".
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function targetVsRealisasi(FilterLaporan $f): Collection
    {
        $tahun = $f->tahun ?? (int) date('Y');
        $bulan = $f->bulan;

        $realisasi = Unit::query()
            ->whereNotNull('units.via')
            // Baris tanpa tanggal tetap dihitung (lihat terapkanTahun()).
            ->where(function (Builder $w) use ($tahun, $bulan): void {
                $w->where(function (Builder $x) use ($tahun): void {
                    $x->whereYear('units.tgl_terjual', $tahun)->orWhereNull('units.tgl_terjual');
                });
                if ($bulan !== null) {
                    $w->where(function (Builder $x) use ($bulan): void {
                        $x->whereMonth('units.tgl_terjual', $bulan)->orWhereNull('units.tgl_terjual');
                    });
                }
            })
            ->when($f->marketingId !== null, fn (Builder $q) => $q->where('units.marketing_id', $f->marketingId))
            ->selectRaw('COALESCE(marketings.nama, "(tanpa marketing)") as marketing')
            ->selectRaw('COALESCE(SUM(units.price_list), 0) as realisasi')
            ->leftJoin('marketings', 'marketings.id', '=', 'units.marketing_id')
            ->groupBy('marketings.nama')
            ->pluck('realisasi', 'marketing');

        $targetTahun = Target::query()
            ->where('tahun', $tahun)
            ->whereNull('bulan')
            ->join('marketings', 'marketings.id', '=', 'targets.marketing_id')
            ->pluck('targets.nilai', 'marketings.nama');

        $targetBulan = collect();
        if ($bulan !== null) {
            $targetBulan = Target::query()
                ->where('tahun', $tahun)
                ->where('bulan', $bulan)
                ->join('marketings', 'marketings.id', '=', 'targets.marketing_id')
                ->pluck('targets.nilai', 'marketings.nama');
        }

        $nama = Marketing::query()
            ->orderBy('nama')
            ->when($f->marketingId !== null, fn (Builder $q) => $q->where('id', $f->marketingId))
            ->pluck('nama')
            ->merge($realisasi->keys())
            ->unique()
            ->sort()
            ->values();

        return $nama->map(function (string $marketing) use ($realisasi, $targetTahun, $targetBulan, $bulan): array {
            $real = (float) ($realisasi[$marketing] ?? 0);
            $tgt = isset($targetTahun[$marketing]) ? (float) $targetTahun[$marketing] : null;
            $tgtBulan = $bulan !== null && isset($targetBulan[$marketing]) ? (float) $targetBulan[$marketing] : null;

            return [
                'marketing' => $marketing,
                'target_tahun' => $tgt,
                'realisasi_tahun' => $real,
                'tahun_persen' => ($tgt !== null && $tgt > 0) ? round($real / $tgt * 100, 2) : null,
                'kurang' => $tgt !== null ? max(0, $tgt - $real) : null,
                'target_bulan' => $tgtBulan,
                'bulan_persen' => ($tgtBulan !== null && $tgtBulan > 0) ? round($real / $tgtBulan * 100, 2) : null,
            ];
        });
    }

    // -----------------------------------------------------------------
    // Ekspresi SQL portabel
    // -----------------------------------------------------------------

    /**
     * Ambil angka bulan dari kolom tanggal, sesuai driver database.
     *
     * Produksi memakai MySQL, test memakai SQLite in-memory — dan SQLite tidak
     * mengenal MONTH(). Tanpa ini, laporan yang benar di produksi gagal di test
     * (dan sebaliknya), sehingga regresinya tidak pernah ketahuan.
     */
    private function sqlBulan(string $kolom): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? "CAST(strftime('%m', {$kolom}) AS INTEGER)"
            : "MONTH({$kolom})";
    }

    /**
     * Ambil angka tahun dari kolom tanggal, sesuai driver database.
     */
    private function sqlTahun(string $kolom): string
    {
        return DB::connection()->getDriverName() === 'sqlite'
            ? "CAST(strftime('%Y', {$kolom}) AS INTEGER)"
            : "YEAR({$kolom})";
    }

    // -----------------------------------------------------------------
    // Helper filter
    // -----------------------------------------------------------------

    /**
     * @param  Builder<Unit>  $q
     */
    private function terapkanGudang(Builder $q, FilterLaporan $f): void
    {
        if ($f->gudangId !== null) {
            $q->where('units.gudang_id', $f->gudangId);
        }
    }

    /**
     * @param  Builder<Unit>  $q
     */
    private function terapkanMarketing(Builder $q, FilterLaporan $f): void
    {
        if ($f->marketingId !== null) {
            $q->where('units.marketing_id', $f->marketingId);
        }
    }

    /**
     * @param  Builder<Unit>  $q
     */
    private function terapkanTahun(Builder $q, FilterLaporan $f): void
    {
        if ($f->tahun !== null) {
            // Baris ber-tanggal kosong IKUT disertakan. `whereYear()` sendirian
            // membuangnya, dan itu membuat unit terjual tanpa tanggal hilang
            // dari laporan — uangnya lenyap dari total. Sudah terbukti saat uji
            // (GB-3219: Rp 4.355.000 hilang).
            $q->where(function (Builder $w) use ($f): void {
                $w->whereYear('units.tgl_terjual', $f->tahun)
                    ->orWhereNull('units.tgl_terjual');
            });
        }
    }

    /**
     * @param  Builder<Unit>  $q
     */
    private function terapkanPeriode(Builder $q, FilterLaporan $f, string $kolom): void
    {
        // Sama seperti terapkanTahun(): baris tanpa tanggal tidak boleh
        // terbuang oleh filter periode.
        if ($f->tahun !== null) {
            $q->where(function (Builder $w) use ($f, $kolom): void {
                $w->whereYear($kolom, $f->tahun)->orWhereNull($kolom);
            });
        }

        if ($f->bulan !== null) {
            $q->where(function (Builder $w) use ($f, $kolom): void {
                $w->whereMonth($kolom, $f->bulan)->orWhereNull($kolom);
            });
        }
    }

    /**
     * Daftar tahun yang tersedia di ledger — untuk isi dropdown filter.
     *
     * @return array<int, int>
     */
    public function tahunTersedia(): array
    {
        $tahun = Unit::query()
            ->whereNotNull('tgl_terjual')
            ->selectRaw('DISTINCT '.$this->sqlTahun('tgl_terjual').' as thn')
            ->orderByDesc('thn')
            ->pluck('thn')
            ->map(fn ($t) => (int) $t)
            ->all();

        if ($tahun === []) {
            return [(int) date('Y')];
        }

        // Selalu sertakan tahun berjalan supaya laporan tahun ini bisa dibuka
        // walau belum ada penjualan.
        if (! in_array((int) date('Y'), $tahun, true)) {
            array_unshift($tahun, (int) date('Y'));
        }

        return $tahun;
    }

    /**
     * Persentase tarif aktif — dipakai laporan untuk menampilkan keterangan.
     */
    public function tarif(): array
    {
        return [
            'ppn' => Setting::angka(Setting::PPN_PERSEN),
            'setor' => Setting::angka(Setting::PERSEN_SETOR_SMI),
            'tim' => Setting::angka(Setting::PERSEN_TIM_LEADER),
        ];
    }

    /**
     * Ringkasan angka untuk kartu di atas tabel.
     *
     * @return array<string, mixed>
     */
    public function ringkasan(FilterLaporan $f): array
    {
        $siapEdar = Unit::query()->where('units.status', 'ready');
        $this->terapkanGudang($siapEdar, $f);

        $terjual = Unit::query()->whereNotNull('units.via');
        $this->terapkanGudang($terjual, $f);
        $this->terapkanMarketing($terjual, $f);
        $this->terapkanPeriode($terjual, $f, 'units.tgl_terjual');

        $piutang = Unit::query()->whereNotNull('units.via')->where('units.status_pembayaran', 'blm_transfer');
        $this->terapkanGudang($piutang, $f);
        $this->terapkanMarketing($piutang, $f);

        return [
            'siap_edar_pcs' => (clone $siapEdar)->count(),
            'siap_edar_nilai' => (float) (clone $siapEdar)->sum('price_list'),
            'terjual_pcs' => (clone $terjual)->count(),
            'terjual_nilai' => (float) (clone $terjual)->sum('price_list'),
            'terjual_profit' => (float) (clone $terjual)->sum('profit_smi'),
            'piutang_pcs' => (clone $piutang)->count(),
            'piutang_nilai' => (float) (clone $piutang)->sum('price_list'),
        ];
    }

    /**
     * Total kolom untuk footer tabel.
     *
     * @param  Collection<int, array<string, mixed>>  $baris
     * @param  array<int, string>  $kolom
     * @return array<string, float>
     */
    public function total(Collection $baris, array $kolom): array
    {
        $hasil = [];

        foreach ($kolom as $k) {
            $hasil[$k] = (float) $baris->sum(fn ($b) => is_numeric($b[$k] ?? null) ? $b[$k] : 0);
        }

        return $hasil;
    }
}
