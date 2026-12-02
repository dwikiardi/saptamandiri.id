<?php

namespace App\Filament\Widgets;

use App\Enums\StatusPembayaran;
use App\Enums\StatusUnit;
use App\Enums\ViaPenjualan;
use App\Models\Barang;
use App\Models\BarangVarian;
use App\Models\Gudang;
use App\Models\Marketing;
use App\Models\Unit;
use Filament\Widgets\Widget;
use Illuminate\Support\Collection;

/**
 * Dashboard Gudang Siap Edar — padanan sheet dengan nama yang sama.
 *
 * Empat blok: stok tersedia per area, tagihan berjalan per marketing,
 * penjualan nasional per bulan, dan ranking produk terlaris.
 */
class DashboardGudangSiapEdar extends Widget
{
    protected string $view = 'filament.widgets.dashboard-gudang-siap-edar';

    protected int|string|array $columnSpan = 'full';

    /** Tampil setelah kartu ringkasan & antrean admin. */
    protected static ?int $sort = 4;

    /** Filter detail stok (blok kiri). */
    public ?int $barangId = null;

    public ?string $tipe = null;

    public ?string $size = null;

    /** Filter laporan penjualan nasional. */
    public int $bulan;

    public int $tahun;

    /** @var array<string, string> */
    protected $queryString = [
        'barangId' => ['except' => null],
        'tipe' => ['except' => null],
        'size' => ['except' => null],
        'bulan' => ['except' => null],
        'tahun' => ['except' => null],
    ];

    public const NAMA_BULAN = [
        1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April', 5 => 'Mei', 6 => 'Juni',
        7 => 'Juli', 8 => 'Agustus', 9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember',
    ];

    public function mount(): void
    {
        $this->bulan = (int) now()->month;
        $this->tahun = (int) now()->year;
    }

    /**
     * Stok siap edar yang masih tersedia, per area gudang.
     *
     * @return array{baris: Collection<int, object>, total: int}
     */
    public function stokPerArea(): array
    {
        $baris = Unit::query()
            ->join('gudangs', 'gudangs.id', '=', 'units.gudang_id')
            ->where('units.status', StatusUnit::Ready)
            ->where('gudangs.tipe', 'siap_edar')
            ->groupBy('gudangs.nama')
            ->orderBy('gudangs.nama')
            ->selectRaw('gudangs.nama as area, COUNT(*) as pcs')
            ->get();

        return ['baris' => $baris, 'total' => (int) $baris->sum('pcs')];
    }

    /**
     * @return array<int, string>
     */
    public function daftarBarang(): array
    {
        return Barang::query()->where('aktif', true)->orderBy('nama')->pluck('nama', 'id')->all();
    }

    /**
     * @return array<int, string>
     */
    public function daftarTipe(): array
    {
        return BarangVarian::query()
            ->when($this->barangId !== null, fn ($q) => $q->where('barang_id', $this->barangId))
            ->distinct()->orderBy('tipe_excel')->pluck('tipe_excel', 'tipe_excel')->all();
    }

    /**
     * @return array<int, string>
     */
    public function daftarSize(): array
    {
        return BarangVarian::query()
            ->when($this->barangId !== null, fn ($q) => $q->where('barang_id', $this->barangId))
            ->when($this->tipe !== null, fn ($q) => $q->where('tipe_excel', $this->tipe))
            ->distinct()
            ->orderByRaw("FIELD(size, 'S', 'M', 'L', 'XL', '2XL', '3XL', 'All Size')")
            ->orderBy('size')
            ->pluck('size', 'size')
            ->all();
    }

    /**
     * Detail harga & stok untuk satu kombinasi barang + RT/LT/Univ + size.
     *
     * @return array<string, mixed>|null
     */
    public function detailStok(): ?array
    {
        if ($this->barangId === null || $this->tipe === null || $this->size === null) {
            return null;
        }

        $varian = BarangVarian::query()
            ->where('barang_id', $this->barangId)
            ->where('tipe_excel', $this->tipe)
            ->where('size', $this->size)
            ->first();

        if ($varian === null) {
            return null;
        }

        $perArea = Unit::query()
            ->join('gudangs', 'gudangs.id', '=', 'units.gudang_id')
            ->where('units.status', StatusUnit::Ready)
            ->where('units.barang_varian_id', $varian->id)
            ->groupBy('gudangs.nama')
            ->orderBy('gudangs.nama')
            ->selectRaw('gudangs.nama as area, COUNT(*) as pcs')
            ->get();

        return [
            'nama' => $varian->nama_varian,
            'kode' => $varian->kode_varian,
            'harga_beli_usd' => (float) $varian->harga_beli_usd,
            'price_list' => (float) $varian->price_list,
            'setor_smi' => (float) $varian->setor_smi,
            'harga_pokok' => (float) $varian->harga_pokok,
            'profit_smi' => (float) $varian->profit_smi,
            'per_area' => $perArea,
            'total' => (int) $perArea->sum('pcs'),
        ];
    }

    /**
     * Tagihan berjalan: unit sudah terjual tapi uangnya belum diterima SMI,
     * dipecah per marketing dan per jalur penjualan.
     *
     * @return array{baris: list<array<string, mixed>>, subtotal: array<string, float|int>, harga_pokok: float, profit: float}
     */
    public function tagihanBerjalan(): array
    {
        $unit = Unit::query()
            ->with('marketing')
            ->whereNotNull('tgl_terjual')
            ->whereNotIn('status_pembayaran', [StatusPembayaran::SudahTransfer])
            ->get();

        $perMarketing = [];

        foreach ($unit as $u) {
            $nama = $u->marketing?->nama ?? 'Tanpa Marketing';
            $perMarketing[$nama] ??= [
                'marketing' => $nama,
                'pcs_reg' => 0, 'nilai_reg' => 0.0,
                'pcs_rs' => 0, 'nilai_rs' => 0.0,
                'pcs_donasi' => 0, 'nilai_donasi' => 0.0,
            ];

            $nilai = $u->totalTransfer() > 0 ? $u->totalTransfer() : (float) $u->price_list;

            match ($u->via) {
                ViaPenjualan::RS => [$perMarketing[$nama]['pcs_rs']++, $perMarketing[$nama]['nilai_rs'] += $nilai],
                ViaPenjualan::Donasi => [$perMarketing[$nama]['pcs_donasi']++, $perMarketing[$nama]['nilai_donasi'] += $nilai],
                default => [$perMarketing[$nama]['pcs_reg']++, $perMarketing[$nama]['nilai_reg'] += $nilai],
            };
        }

        ksort($perMarketing);

        $subtotal = ['pcs_reg' => 0, 'nilai_reg' => 0.0, 'pcs_rs' => 0, 'nilai_rs' => 0.0, 'pcs_donasi' => 0, 'nilai_donasi' => 0.0];
        foreach ($perMarketing as $r) {
            foreach ($subtotal as $k => $v) {
                $subtotal[$k] = $v + $r[$k];
            }
        }

        return [
            'baris' => array_values($perMarketing),
            'subtotal' => $subtotal,
            'harga_pokok' => (float) $unit->sum(fn (Unit $u): float => (float) $u->harga_pokok),
            'profit' => (float) $unit->sum(fn (Unit $u): float => (float) $u->profit_smi),
        ];
    }

    /**
     * Penjualan nasional: bulan terpilih + rekap 12 bulan pada tahun itu.
     *
     * @return array{bulan: array<string, mixed>, tahun: list<array<string, mixed>>, total_tahun: array<string, float|int>}
     */
    public function penjualanNasional(): array
    {
        $unit = Unit::query()
            ->whereNotNull('tgl_terjual')
            ->whereYear('tgl_terjual', $this->tahun)
            ->get(['tgl_terjual', 'via', 'price_list']);

        $perBulan = [];
        for ($b = 1; $b <= 12; $b++) {
            $perBulan[$b] = ['bulan' => $b, 'pcs' => 0, 'nilai' => 0.0, 'regular' => 0, 'rs' => 0, 'donasi' => 0];
        }

        foreach ($unit as $u) {
            $b = (int) $u->tgl_terjual->month;
            $perBulan[$b]['pcs']++;
            $perBulan[$b]['nilai'] += (float) $u->price_list;

            match ($u->via) {
                ViaPenjualan::RS => $perBulan[$b]['rs']++,
                ViaPenjualan::Donasi => $perBulan[$b]['donasi']++,
                default => $perBulan[$b]['regular']++,
            };
        }

        return [
            'bulan' => $perBulan[$this->bulan],
            'tahun' => array_values($perBulan),
            'total_tahun' => [
                'pcs' => array_sum(array_column($perBulan, 'pcs')),
                'nilai' => array_sum(array_column($perBulan, 'nilai')),
            ],
        ];
    }

    /**
     * Ranking produk terlaris: sudah terjual dihitung sejak status terjual,
     * walau transfernya belum masuk (sesuai catatan di sheet).
     *
     * @return array{baris: list<array<string, mixed>>, total: int, bulan: int}
     */
    public function produkTerlaris(): array
    {
        $unit = Unit::query()
            ->with(['barang:id,nama', 'marketing:id,nama'])
            ->whereNotNull('tgl_terjual')
            ->whereYear('tgl_terjual', $this->tahun)
            ->get(['barang_id', 'marketing_id', 'tgl_terjual']);

        $perBarang = [];
        $perMarketing = [];

        foreach ($unit as $u) {
            $nama = $u->barang?->nama ?? 'Tanpa Barang';
            $perBarang[$nama] = ($perBarang[$nama] ?? 0) + 1;

            $sales = $u->marketing?->nama;
            if ($sales !== null) {
                $perMarketing[$nama][$sales] = ($perMarketing[$nama][$sales] ?? 0) + 1;
            }
        }

        arsort($perBarang);

        $bulanBerjalan = $this->tahun === (int) now()->year ? max(1, (int) now()->month) : 12;

        $baris = [];
        $no = 0;
        foreach ($perBarang as $nama => $pcs) {
            $no++;
            $top = $perMarketing[$nama] ?? [];
            arsort($top);

            $baris[] = [
                'no' => $no,
                'nama' => $nama,
                'pcs' => $pcs,
                'rata' => (int) round($pcs / $bulanBerjalan),
                'marketing' => array_key_first($top),
                'marketing_pcs' => $top === [] ? 0 : reset($top),
            ];
        }

        return ['baris' => $baris, 'total' => array_sum($perBarang), 'bulan' => $bulanBerjalan];
    }

    /**
     * @return array<int, string>
     */
    public function daftarMarketing(): array
    {
        return Marketing::query()->orderBy('nama')->pluck('nama', 'id')->all();
    }

    public static function rupiah(float|int|null $nilai): string
    {
        return 'Rp '.number_format((float) $nilai, 0, ',', '.');
    }
}
