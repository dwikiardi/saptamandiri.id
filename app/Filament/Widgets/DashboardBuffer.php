<?php

namespace App\Filament\Widgets;

use App\Enums\TipeMutasiBuffer;
use App\Filament\Resources\BufferRequests\Schemas\BufferRequestForm;
use App\Filament\Resources\BufferStocks\BufferStockResource;
use App\Models\Barang;
use App\Models\BarangVarian;
use App\Models\BufferStock;
use App\Models\BufferStockMovement;
use App\Support\Laporan\LaporanService;
use App\Support\Rupiah;
use Filament\Forms\Components\Select;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Components\Utilities\Set;
use Filament\Schemas\Concerns\InteractsWithSchemas;
use Filament\Schemas\Contracts\HasSchemas;
use Filament\Schemas\Schema;
use Filament\Widgets\Widget;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Livewire\WithPagination;

/**
 * Dashboard Gudang Buffer Stock — blok sheet Excel klien, tampil di Dasbor.
 *
 * Satu widget lebar penuh, bukan widget kecil terpisah: bloknya dibaca
 * berurutan sebagai satu lembar kerja (total aset → pilih barang → yang perlu
 * diorder → barang paling banyak masuk). Kalau dipecah jadi kartu terpisah,
 * mata operator harus melompat-lompat mengikuti urutan grid.
 *
 * Semua angka dihitung dari database: tidak ada file kedua yang harus
 * dicocokkan, dan angka yang tampil selalu stok hari ini.
 *
 * Harga memakai harga MASTER varian saat ini (bukan snapshot unit) — pertanyaan
 * blok total adalah "berapa nilai barang yang masih menumpuk di transit hari
 * ini", sejalan dengan RingkasanBuffer dan kolom Beli Pabrik di daftar buffer.
 */
class DashboardBuffer extends Widget implements HasSchemas
{
    use InteractsWithSchemas;
    use WithPagination;

    protected string $view = 'filament.widgets.dashboard-buffer';

    /**
     * WAJIB non-lazy, mengikuti RingkasanAset: pada widget lazy, Livewire
     * melewatkan registrasi listener di mount pertama sehingga `wire:model.live`
     * pada dropdown (brand, barang, tahun) tidak hidup. Dipilih non-lazy juga
     * karena blok ini yang dicari orang lebih dulu — angkanya sudah ada di HTML
     * sejak awal, tidak menunggu scroll.
     */
    protected static bool $isLazy = false;

    /** Lebar penuh: lima blok bertingkat butuh ruang, bukan kolom dashboard. */
    protected int|string|array $columnSpan = 'full';

    protected static ?int $sort = 3;

    /** Blok 4 — banyak baris, jadi dipaginasi supaya tidak memanjang ke bawah. */
    protected int $perHalamanMenipis = 10;

    /** Filter brand blok 1: kosong = All. */
    public string $brand = '';

    /**
     * Blok 3 — state form Filament. Select::searchable() membuka dropdown
     * native Filament dengan kotak pencarian di atas opsi.
     *
     * @var array<string, mixed>|null
     */
    public ?array $data = [
        'barang_id' => null,
        'tipe' => null,
        'size' => null,
    ];

    public function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Select::make('barang_id')
                    ->label('Nama Barang')
                    ->options(fn (): array => $this->pilihanBarang())
                    ->searchable()
                    ->live()
                    ->afterStateUpdated(function (Set $set): void {
                        $set('tipe', null);
                        $set('size', null);
                    }),
                Select::make('tipe')
                    ->label('RT/LT/Univ')
                    ->options(fn (Get $get): array => BufferRequestForm::pilihan($get('barang_id'), null))
                    ->searchable()
                    ->live()
                    ->disabled(fn (Get $get): bool => blank($get('barang_id')))
                    ->afterStateUpdated(fn (Set $set) => $set('size', null)),
                Select::make('size')
                    ->label('Size/All Size')
                    ->options(fn (Get $get): array => BufferRequestForm::pilihan($get('barang_id'), $get('tipe')))
                    ->searchable()
                    ->live()
                    ->disabled(fn (Get $get): bool => blank($get('tipe'))),
            ])
            ->statePath('data');
    }

    /** Blok 5 — periode Jan–Des. */
    public ?int $tahun = null;

    public function mount(): void
    {
        $this->tahun = (int) date('Y');
    }

    /**
     * Marketing tidak bekerja dengan buffer — blok ini tidak ditampilkan sama
     * sekali, bukan menampilkan nol.
     */
    public static function canView(): bool
    {
        return BufferStockResource::bolehKerjaBuffer();
    }

    /**
     * @return array<int, string>
     */
    public function brandTersedia(): array
    {
        return Barang::query()
            ->whereNotNull('brand')
            ->where('brand', '!=', '')
            ->distinct()
            ->orderBy('brand')
            ->pluck('brand')
            ->all();
    }

    /**
     * @return array<int, int>
     */
    public function pilihanTahun(): array
    {
        return app(LaporanService::class)->tahunTersedia();
    }

    /**
     * Pilihan barang untuk blok 3 — semua barang aktif yang punya varian.
     *
     * @return array<int, string>
     */
    public function pilihanBarang(): array
    {
        return Barang::query()
            ->where('aktif', true)
            ->whereHas('varians', fn ($q) => $q->where('aktif', true))
            ->orderBy('nama')
            ->get(['id', 'nama', 'keterangan'])
            ->mapWithKeys(fn (Barang $b): array => [$b->id => static::labelBarang($b)])
            ->all();
    }

    /**
     * Label untuk Select searchable — "MAF0002 - AFO Leaf Spring" apa adanya,
     * sama dengan yang dilihat operator di daftar Stok Buffer.
     */
    public static function labelBarang(Barang $barang): string
    {
        return trim($barang->keterangan ?: $barang->nama);
    }

    /**
     * Enam angka blok 1 & 2. Satu query agregat — nilainya dihitung per baris
     * karena harganya ada di varian, bukan di baris stok.
     *
     * @return array<string, float|int>
     */
    public function agregat(?string $brand): array
    {
        $row = BufferStock::query()
            ->join('barang_varians as bv', 'bv.id', '=', 'buffer_stocks.barang_varian_id')
            ->join('barangs as b', 'b.id', '=', 'buffer_stocks.barang_id')
            ->when(filled($brand), fn ($q) => $q->where('b.brand', $brand))
            ->selectRaw('COALESCE(SUM(buffer_stocks.qty), 0) as pcs')
            ->selectRaw('COALESCE(SUM(buffer_stocks.qty * bv.harga_beli_usd), 0) as beli_usd')
            ->selectRaw('COALESCE(SUM(buffer_stocks.qty * bv.price_list), 0) as pricelist')
            ->selectRaw('COALESCE(SUM(buffer_stocks.qty * bv.setor_smi), 0) as setor')
            ->selectRaw('COALESCE(SUM(buffer_stocks.qty * bv.harga_pokok), 0) as pokok')
            ->selectRaw('COALESCE(SUM(buffer_stocks.qty * bv.profit_smi), 0) as profit')
            ->first();

        return [
            'pcs' => (int) ($row->pcs ?? 0),
            'beli_usd' => (float) ($row->beli_usd ?? 0),
            'pricelist' => (float) ($row->pricelist ?? 0),
            'setor' => (float) ($row->setor ?? 0),
            'pokok' => (float) ($row->pokok ?? 0),
            'profit' => (float) ($row->profit ?? 0),
        ];
    }

    /**
     * Stok tersedia untuk kombinasi yang sedang dipilih di blok 3 (lintas
     * gudang buffer). Kombinasi tak sah = 0, bukan error.
     */
    public function stokTersedia(): int
    {
        $varianId = BufferRequestForm::varianSah([
            'barang_id' => $this->data['barang_id'] ?? null,
            'rt_lt_univ' => $this->data['tipe'] ?? null,
            'size' => $this->data['size'] ?? null,
        ]);

        if ($varianId === null) {
            return 0;
        }

        return (int) BufferStock::query()->where('barang_varian_id', $varianId)->sum('qty');
    }

    /**
     * @return array<int, string>
     */
    public function pilihanTipe(): array
    {
        return BufferRequestForm::pilihan($this->data['barang_id'] ?? null, null);
    }

    /**
     * @return array<int, string>
     */
    public function pilihanSize(): array
    {
        return BufferRequestForm::pilihan($this->data['barang_id'] ?? null, $this->data['tipe'] ?? null);
    }

    /**
     * Blok 4 — varian yang saldonya sudah menyentuh ambang, terendah lebih dulu.
     *
     * Ambangnya tetap satu sumber di BarangVarian (`stock_tipis`/`stock_warning`),
     * jadi tidak ada angka baru yang harus dijaga di dua tempat: yang berubah
     * hanya kata yang ditampilkan, mengikuti sheet.
     *
     * Dipaginasi karena daftarnya bisa panjang (206 varian belum berisi stok)
     * dan tanpa itu blok ini mendorong blok 5 jauh ke bawah.
     *
     * @return LengthAwarePaginator<int, BarangVarian>
     */
    public function stokMenipis(): LengthAwarePaginator
    {
        return BarangVarian::query()
            ->where('barang_varians.aktif', true)
            ->leftJoinSub(
                BufferStock::query()
                    ->selectRaw('barang_varian_id, SUM(qty) as qty')
                    ->groupBy('barang_varian_id'),
                'stok',
                'stok.barang_varian_id', '=', 'barang_varians.id',
            )
            ->whereRaw('COALESCE(stok.qty, 0) <= barang_varians.stock_warning')
            ->select([
                'barang_varians.id',
                'barang_varians.barang_id',
                'barang_varians.tipe_excel',
                'barang_varians.size',
                'barang_varians.stock_tipis',
                'barang_varians.stock_warning',
            ])
            ->selectRaw('COALESCE(stok.qty, 0) as stok')
            ->with('barang:id,nama')
            ->orderByRaw('COALESCE(stok.qty, 0) asc')
            ->orderBy('barang_varians.id')
            ->paginate($this->perHalamanMenipis, pageName: 'menipis');
    }

    /**
     * Blok 4 memakai kata sheet, bukan label master: sheet hanya mengenal dua
     * nilai yang ditampilkan, "warning" dan "menipis". Ambang `stock_tipis`
     * (yang paling kritis) = "Menipis".
     */
    public function labelStatus(int $qty, int $tipis, int $warning): string
    {
        return BarangVarian::warnaStatus($qty, $tipis, $warning) === 'danger'
            ? 'Menipis'
            : 'Warning';
    }

    /**
     * Blok 5 — barang paling banyak masuk ke gudang buffer pada tahun terpilih.
     *
     * Dibaca dari `buffer_stock_movements` (jejak audit), bukan dari stok
     * terkini: yang ditanya adalah berapa yang PERNAH masuk, dan angka itu tidak
     * boleh berubah hanya karena barangnya sudah diambil ke siap edar.
     * Penyesuaian/koreksi tidak ikut dihitung — hanya mutasi Masuk.
     *
     * @return \Illuminate\Support\Collection<int, object>
     */
    public function produkMasukTerbanyak(): \Illuminate\Support\Collection
    {
        return BufferStockMovement::query()
            ->where('tipe', TipeMutasiBuffer::Masuk)
            ->whereYear('tanggal', $this->tahun ?? (int) date('Y'))
            ->select('barang_id')
            ->selectRaw('SUM(qty) as masuk')
            ->groupBy('barang_id')
            ->orderByDesc('masuk')
            ->with('barang:id,nama,keterangan')
            ->limit(10)
            ->get();
    }

    public function labelRupiah(float|int|null $nilai): string
    {
        return Rupiah::format($nilai);
    }

    public function labelUsd(float|int|null $nilai): string
    {
        return '$ '.number_format((float) $nilai, 2, '.', ',');
    }

    /**
     * Ringkasan yang dipakai blade — dihitung sekali per render supaya query
     * agregat tidak jalan berkali-kali hanya karena blade memanggilnya lagi.
     *
     * @return array<string, mixed>
     */
    public function ringkasan(): array
    {
        return [
            'total' => $this->agregat($this->brand ?: null),
            'stokTersedia' => $this->stokTersedia(),
            'menipis' => $this->stokMenipis(),
            'masukTerbanyak' => $this->produkMasukTerbanyak(),
        ];
    }
}
