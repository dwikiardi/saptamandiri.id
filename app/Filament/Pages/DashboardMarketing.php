<?php

namespace App\Filament\Pages;

use App\Enums\StatusPembayaran;
use App\Enums\StatusUnit;
use App\Models\Unit;
use App\Support\Laporan\LaporanService;
use App\Support\Laporan\PenulisXlsx;
use App\Support\Rupiah;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Dashboard marketing — read-only (PLAN §7b).
 *
 * Marketing hanya melihat penjualannya SENDIRI. Batasnya dari
 * `Unit::untukPengguna()` yang untuk role marketing memakai `marketing_id`,
 * jadi halaman ini tidak perlu menambahkan filter sendiri — dan tidak mungkin
 * lupa memasangnya.
 *
 * Halaman ini otomatis muncul begitu `SMI_MARKETING_AKSES_PANEL=true` dan user
 * marketing dibuat. Sebelum itu, halaman ini tidak bisa dibuka siapa pun
 * kecuali marketing yang setelannya menyala (lihat canAccess()).
 */
class DashboardMarketing extends Page
{
    protected string $view = 'filament.pages.dashboard-marketing';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedChartBarSquare;

    protected static ?string $title = 'Laporan Penjualan Saya';

    protected static ?string $navigationLabel = 'Laporan Penjualan';

    protected static ?int $navigationSort = 1;

    // Sales dapat satu-satunya akses Operasional: menampilkan penjualan & status
    // transfer. Submenu Operasional lain (Unit, Buffer Stock, Pengiriman, Setoran
    // dst) tetap tertutup untuk role marketing.
    protected static string|\UnitEnum|null $navigationGroup = 'Laporan';

    public ?int $tahun = null;

    public function mount(): void
    {
        $this->tahun = (int) date('Y');
    }

    /**
     * Hanya untuk role marketing yang aksesnya sudah dinyalakan.
     *
     * Admin & supervisor TIDAK memakai halaman ini — mereka sudah punya
     * Laporan yang jauh lebih lengkap, jadi tidak perlu diduplikasi.
     */
    public static function canAccess(): bool
    {
        $user = Auth::user();

        return $user?->role === \App\Enums\Role::Marketing
            && (bool) config('smi.marketing.akses_panel');
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }

    /**
     * @return array<int, int>
     */
    public function pilihanTahun(): array
    {
        return app(LaporanService::class)->tahunTersedia();
    }

    /**
     * Angka ringkasan untuk kartu.
     *
     * @return array<string, mixed>
     */
    public function ringkasan(): array
    {
        $dasar = Unit::query()->untukPengguna()->whereNotNull('via');

        $terjualTahun = (clone $dasar)->whereYear('tgl_terjual', $this->tahun);

        return [
            'terjual_tahun_pcs' => (clone $terjualTahun)->count(),
            'terjual_tahun_nilai' => (float) (clone $terjualTahun)->sum('price_list'),
            'terjual_tahun_profit' => (float) (clone $terjualTahun)->sum('profit_smi'),
            'piutang_pcs' => (clone $dasar)->where('status_pembayaran', StatusPembayaran::BelumTransfer)->count(),
            'piutang_nilai' => (float) (clone $dasar)->where('status_pembayaran', StatusPembayaran::BelumTransfer)->sum('price_list'),
        ];
    }

    /**
     * Penjualan per bulan pada tahun terpilih.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function perBulan(): Collection
    {
        // Ekspresi bulan portabel: produksi MySQL, test SQLite in-memory —
        // SQLite tidak mengenal MONTH(). Lihat LaporanService::sqlBulan().
        $sqlBulan = DB::connection()->getDriverName() === 'sqlite'
            ? "CAST(strftime('%m', tgl_terjual) AS INTEGER)"
            : 'MONTH(tgl_terjual)';

        // Satu query, tiga angka — bukan tiga query yang bisa saling menyimpang.
        $perBulan = Unit::query()
            ->untukPengguna()
            ->whereNotNull('via')
            ->whereYear('tgl_terjual', $this->tahun)
            ->selectRaw("{$sqlBulan} as bln")
            ->selectRaw('COUNT(*) as pcs')
            ->selectRaw('COALESCE(SUM(price_list), 0) as nilai')
            ->selectRaw('COALESCE(SUM(profit_smi), 0) as profit')
            ->groupBy('bln')
            ->get()
            ->keyBy('bln');

        return collect(LaporanService::NAMA_BULAN)->map(fn (string $nama, int $nomor): array => [
            'bulan' => $nama,
            'pcs' => (int) ($perBulan[$nomor]->pcs ?? 0),
            'nilai' => (float) ($perBulan[$nomor]->nilai ?? 0),
            'profit' => (float) ($perBulan[$nomor]->profit ?? 0),
        ])->values();
    }

    /**
     * Penjualan per minggu pada tahun terpilih.
     *
     * Hanya minggu yang ada penjualannya yang ditampilkan — tahun penuh berisi
     * 52 baris kosong kalau semua dipaksa tampil. Minggu dihitung Senin–Minggu
     * (`WEEK(..., 1)` di MySQL = ISO), sama dengan periode setoran.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function perMinggu(): Collection
    {
        $sqlMinggu = DB::connection()->getDriverName() === 'sqlite'
            ? "CAST(strftime('%W', tgl_terjual) AS INTEGER)"
            : 'WEEK(tgl_terjual, 1)';

        $perMinggu = Unit::query()
            ->untukPengguna()
            ->whereNotNull('via')
            ->whereYear('tgl_terjual', $this->tahun)
            ->selectRaw("{$sqlMinggu} as mgu")
            ->selectRaw('COUNT(*) as pcs')
            ->selectRaw('COALESCE(SUM(price_list), 0) as nilai')
            ->selectRaw('COALESCE(SUM(profit_smi), 0) as profit')
            ->groupBy('mgu')
            ->orderBy('mgu')
            ->get();

        return $perMinggu->map(function ($row): array {
            $awal = \Illuminate\Support\Carbon::now()->setISODate($this->tahun, (int) $row->mgu)->startOfWeek();

            return [
                'label' => 'Minggu ke-'.$row->mgu.' ('.$awal->format('d/m').'–'.$awal->copy()->endOfWeek()->format('d/m').')',
                'pcs' => (int) $row->pcs,
                'nilai' => (float) $row->nilai,
                'profit' => (float) $row->profit,
            ];
        })->values();
    }

    /**
     * Remainder transfer per minggu — bulan berjalan.
     *
     * Baris per minggu: berapa unit terjual, nilai, dan berapa yang
     * tanggal transfer-nya masih kosong (piutang sales itu sendiri).
     * Dasarnya sama dengan ringkasan: unit milik user ini saja.
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function remainderMingguan(): Collection
    {
        $sqlMinggu = DB::connection()->getDriverName() === 'sqlite'
            ? "CAST(strftime('%W', tgl_terjual) AS INTEGER)"
            : 'WEEK(tgl_terjual, 1)';

        $minggu = Unit::query()
            ->untukPengguna()
            ->whereNotNull('via')
            ->whereYear('tgl_terjual', (int) date('Y'))
            ->whereMonth('tgl_terjual', (int) date('n'))
            ->selectRaw("{$sqlMinggu} as mgu")
            ->selectRaw('COUNT(*) as pcs')
            ->selectRaw('COALESCE(SUM(price_list), 0) as nilai')
            ->selectRaw("SUM(CASE WHEN tgl_transfer_ke_smi IS NULL THEN 1 ELSE 0 END) as belum_pcs")
            ->selectRaw("COALESCE(SUM(CASE WHEN tgl_transfer_ke_smi IS NULL THEN price_list ELSE 0 END), 0) as belum_nilai")
            ->groupBy('mgu')
            ->get()
            ->keyBy('mgu');

        $hariPertama = now()->startOfMonth();
        $mingguPertama = (int) $hariPertama->format('W');
        $mingguTerakhir = (int) now()->format('W');

        return collect(range($mingguPertama, $mingguTerakhir))->values()->map(fn (int $m): array => [
            'label' => 'Minggu ke-'.$m,
            'pcs' => (int) ($minggu[$m]->pcs ?? 0),
            'nilai' => (float) ($minggu[$m]->nilai ?? 0),
            'belum_pcs' => (int) ($minggu[$m]->belum_pcs ?? 0),
            'belum_nilai' => (float) ($minggu[$m]->belum_nilai ?? 0),
        ]);
    }

    /**
     * Daftar unit yang dijual marketing ini (read-only, tanpa aksi ubah).
     *
     * @return Collection<int, array<string, mixed>>
     */
    public function daftarPenjualan(): Collection
    {
        return Unit::query()
            ->untukPengguna()
            ->with(['barang:id,nama', 'varian:id,kode_varian,nama_varian', 'customer:id,nama'])
            ->whereNotNull('via')
            ->orderByDesc('tgl_terjual')
            ->orderByDesc('id')
            ->limit(200)
            ->get()
            ->map(fn (Unit $u): array => [
                'kode_gb' => $u->kode_gb,
                'nama_barang' => $u->varian?->nama_varian ?? $u->barang?->nama ?? '-',
                'size' => $u->size ?? '-',
                'tgl_terjual' => $u->tgl_terjual?->format('d/m/Y') ?? '-',
                'via' => $u->via?->getLabel() ?? '-',
                'customer' => $u->customer?->nama ?? '-',
                'price_list' => (float) $u->price_list,
                'status_bayar' => $u->status_pembayaran?->getLabel() ?? '-',
            ]);
    }

    /**
     * Unduh penjualan sendiri sebagai XLSX.
     */
    public function unduh(): BinaryFileResponse
    {
        $baris = $this->daftarPenjualan();
        $nama = Auth::user()?->marketing?->nama ?? 'marketing';

        $laporan = [
            'judul' => "Penjualan Saya — {$nama} ({$this->tahun})",
            'catatan' => 'Hanya memuat penjualan atas nama Anda sendiri.',
            'kolom' => [
                ['label' => 'Kode GB', 'kunci' => 'kode_gb', 'tipe' => 'teks'],
                ['label' => 'Nama Barang', 'kunci' => 'nama_barang', 'tipe' => 'teks'],
                ['label' => 'Size', 'kunci' => 'size', 'tipe' => 'teks'],
                ['label' => 'Tgl Terjual', 'kunci' => 'tgl_terjual', 'tipe' => 'teks'],
                ['label' => 'Jalur', 'kunci' => 'via', 'tipe' => 'teks'],
                ['label' => 'Pelanggan', 'kunci' => 'customer', 'tipe' => 'teks'],
                ['label' => 'Harga Jual', 'kunci' => 'price_list', 'tipe' => 'rupiah', 'total' => true],
                ['label' => 'Status Bayar', 'kunci' => 'status_bayar', 'tipe' => 'teks'],
            ],
            'baris' => $baris,
        ];

        $berkas = 'penjualan-saya-'.$this->tahun.'.xlsx';
        $path = Storage::disk('local')->path('laporan/'.$berkas);

        if (! is_dir(dirname($path))) {
            mkdir(dirname($path), 0755, true);
        }

        app(PenulisXlsx::class)->tulis($laporan, $path);

        return response()->download($path, $berkas)->deleteFileAfterSend(true);
    }
}
