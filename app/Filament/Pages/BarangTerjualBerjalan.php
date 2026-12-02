<?php

namespace App\Filament\Pages;

use App\Filament\Concerns\AksesTerbatas;
use App\Models\BarangVarian;
use App\Models\Gudang;
use App\Models\Unit;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * Rekap barang terjual per bulan — padanan sheet "Barang Terjual Berjalan".
 *
 * Satu baris = satu kombinasi barang + RT/LT/Univ + size. Semua kombinasi
 * tetap ditampilkan walau penjualannya nol, supaya formasi size tiap barang
 * kelihatan sama seperti di sheet.
 */
class BarangTerjualBerjalan extends Page
{
    use AksesTerbatas;

    protected string $view = 'filament.pages.barang-terjual-berjalan';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTableCells;

    protected static string|\UnitEnum|null $navigationGroup = 'Penjualan';

    protected static ?int $navigationSort = 5;

    protected static ?string $navigationLabel = 'Barang Terjual Berjalan';

    protected static ?string $title = 'Barang Terjual Berjalan';

    public int $tahun;

    public ?int $gudangId = null;

    /** @var array<string, string> */
    protected $queryString = ['tahun' => ['except' => null], 'gudangId' => ['except' => null]];

    /** @var list<string> */
    public const BULAN = ['jan', 'feb', 'mar', 'apr', 'may', 'jun', 'jul', 'aug', 'sep', 'oct', 'nov', 'dec'];

    public function mount(): void
    {
        $this->tahun = (int) now()->year;
    }

    /**
     * @return array<int, string>
     */
    public function daftarGudang(): array
    {
        return Gudang::query()
            ->where('aktif', true)
            ->orderBy('nama')
            ->pluck('nama', 'id')
            ->all();
    }

    public function labelPeriode(): string
    {
        $gudang = $this->gudangId !== null ? (Gudang::find($this->gudangId)?->nama ?? 'Semua Gudang') : 'Semua Gudang';

        return ucfirst($gudang).' - '.$this->tahun;
    }

    /**
     * @return array{baris: list<array<string, mixed>>, total_bulan: array<int, int>, total_pcs: int}
     */
    public function rekap(): array
    {
        // pcs per varian per bulan
        $pcs = Unit::query()
            ->join('barang_varians', 'barang_varians.id', '=', 'units.barang_varian_id')
            ->whereNotNull('units.tgl_terjual')
            ->whereYear('units.tgl_terjual', $this->tahun)
            ->when($this->gudangId !== null, fn ($q) => $q->where('units.gudang_id', $this->gudangId))
            ->selectRaw('barang_varians.id as varian_id, MONTH(units.tgl_terjual) as bulan, COUNT(*) as pcs')
            ->groupBy('barang_varians.id', 'bulan')
            ->get()
            ->groupBy('varian_id');

        $varians = BarangVarian::query()
            ->with('barang')
            ->whereHas('barang')
            ->orderBy('kode_varian')
            ->orderBy('tipe_excel')
            ->orderByRaw("FIELD(size, 'S', 'M', 'L', 'XL', '2XL', '3XL', 'All Size')")
            ->orderBy('size')
            ->get()
            ->groupBy('barang_id')
            // urutan nama barang, sama dengan sheet aslinya
            ->sortBy(fn ($g) => mb_strtolower($g->first()->barang->nama ?? ''));

        $baris = [];
        $totalBulan = array_fill(1, 12, 0);
        $no = 0;

        foreach ($varians as $groupId => $daftar) {
            // urutkan barang berdasarkan kode terkecil, biar sama dengan sheet
            $no++;
            $nama = trim(($daftar->first()->kode_varian ?? '-').' - '.($daftar->first()->barang->nama ?? '-'));

            // kelompokkan per RT/LT/Univ
            $perTipe = $daftar->groupBy('tipe_excel');
            $barisBarang = [];
            $totalBarang = 0;

            foreach ($perTipe as $tipe => $items) {
                $totalTipe = 0;
                $awal = count($barisBarang);

                foreach ($items as $v) {
                    $bulanan = [];
                    $subtotal = 0;
                    $harian = $pcs[$v->id] ?? collect();
                    $harian = $harian->pluck('pcs', 'bulan');

                    for ($b = 1; $b <= 12; $b++) {
                        $n = (int) ($harian[$b] ?? 0);
                        $bulanan[$b] = $n;
                        $subtotal += $n;
                        $totalBulan[$b] += $n;
                    }

                    $totalTipe += $subtotal;

                    $barisBarang[] = [
                        'tipe' => $tipe ?: '-',
                        'size' => $v->size ?: '-',
                        'bulan' => $bulanan,
                        'total_size' => $subtotal,
                        'total_tipe' => null,
                    ];
                }

                $barisBarang[$awal]['total_tipe'] = $totalTipe;
                $barisBarang[$awal]['tipe_rowspan'] = count($items);
                $totalBarang += $totalTipe;
            }

            foreach ($barisBarang as $i => $r) {
                $baris[] = $r + [
                    'no' => $i === 0 ? $no : null,
                    'nama' => $i === 0 ? $nama : null,
                    'rowspan' => count($barisBarang),
                    'total_pcs' => $i === 0 ? $totalBarang : null,
                ];
            }
        }

        return ['baris' => $baris, 'total_bulan' => $totalBulan, 'total_pcs' => array_sum($totalBulan)];
    }
}
