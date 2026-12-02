<?php

namespace App\Filament\Widgets;

use App\Enums\StatusPembayaran;
use App\Enums\StatusUnit;
use App\Enums\ViaPenjualan;
use App\Filament\Resources\Units\Actions\LengkapiStatusTerjualBulkAction;
use Filament\Actions\BulkActionGroup;
use App\Filament\Resources\Units\UnitResource;
use App\Models\Unit;
use App\Models\User;
use App\Support\Rupiah;
use Filament\Actions\Action;
use Filament\Tables\Columns\TextColumn;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Filament\Widgets\TableWidget;

/**
 * Antrean kerja Admin/Finance di dashboard.
 *
 * Kartu "Menunggu Proses Pembayaran" di RingkasanAset hanya memberi JUMLAH;
 * admin masih harus menebak GB mana yang perlu diisi dan kurang apa. Widget
 * ini menjawab keduanya: satu daftar berisi unit yang menunggu isian
 * (status MenungguAdmin + pembayaran BelumDiproses), plus kolom "Yang Perlu
 * Dilengkapi" yang menyebut kolom yang masih kosong per GB — untuk RS itu
 * Nama PT/RS + No. Invoice + Nilai Invoice.
 *
 * Aksi "Lengkapi Status Terjual" per baris dipakai ulang dari halaman aset,
 * jadi admin bisa langsung mengisi dari sini tanpa pindah halaman.
 */
class AntreanAdmin extends TableWidget
{
    protected static ?int $sort = 3;

    protected int|string|array $columnSpan = 'full';

    /**
     * Hanya Admin/Finance yang punya pekerjaan ini. Role lain tidak melihat
     * widgetnya sama sekali, bukan sekadar melihat daftar kosong.
     */
    public static function canView(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->bolehVerifikasiPembayaran();
    }

    public function table(Table $table): Table
    {
        return $table
            ->heading('Perlu Dilengkapi Admin/Finance')
            ->description('Barang terjual yang blok penjualannya belum diisi. Lengkapi, lalu unit siap ditagih ke sales.')
            ->query(
                Unit::query()
                    ->untukPengguna()
                    ->menungguIsianAdmin()
                    ->with(['barang', 'varian', 'marketing', 'customer'])
            )
            ->defaultSort('tgl_terjual', 'desc')
            ->poll('30s')
            ->emptyStateHeading('Tidak ada yang menunggu')
            ->emptyStateDescription('Semua barang terjual sudah dilengkapi admin.')
            ->emptyStateIcon('heroicon-o-check-circle')
            ->columns([
                TextColumn::make('kode_gb')
                    ->label('Kode GB')
                    ->weight('bold')
                    ->copyable()
                    ->searchable(),
                TextColumn::make('via')
                    ->label('Jenis')
                    ->badge()
                    ->alignCenter(),
                TextColumn::make('barang.nama')
                    ->label('Nama Barang')
                    ->wrap()
                    ->description(fn (Unit $r): ?string => trim(
                        ($r->rt_lt_univ ?? '').' '.($r->size ?? '')
                    ) ?: null)
                    ->searchable(),
                TextColumn::make('marketing.nama')
                    ->label('Marketing')
                    ->placeholder('—')
                    ->toggleable(),
                // Inti keluhan "data mana yang perlu dilengkapi": sebut
                // kolom yang masih kosong untuk GB ini, bukan cuma status.
                TextColumn::make('kurang')
                    ->label('Yang Perlu Dilengkapi')
                    ->state(fn (Unit $r): string => self::kurangApa($r))
                    ->badge()
                    ->color(fn (string $state): string => str_starts_with($state, 'Lengkap')
                        ? 'success'
                        : 'warning')
                    ->wrap(),
                TextColumn::make('setor_smi')
                    ->label('Setor SMI')
                    ->state(fn (Unit $r): string => Rupiah::format($r->setor_smi))
                    ->alignEnd(),
                TextColumn::make('tgl_terjual')
                    ->label('Tgl Terjual')
                    ->date('d/m/Y')
                    ->sortable(),
            ])
            ->paginated([5, 10, 25])
            // Satu jalan kerja: buka daftar semua GB, centang batch, Lengkapi.
            // Hapus aksi per-baris agar bulk jadi pola eksplisit.
            ->headerActions([
                Action::make('bukaSemua')
                    ->label('Lengkapi GB secara bulk')
                    ->icon(Heroicon::OutlinedArrowTopRightOnSquare)
                    ->url(fn (): string => UnitResource::getUrl('index', [
                        'tableFilters' => ['status_terjual' => ['value' => 'admin']],
                    ])),
            ]);
    }

    /**
     * Kolom mana yang masih kosong untuk unit ini, persis urutan yang
     * diminta sheet — supaya admin tidak menebak.
     */
    private static function kurangApa(Unit $unit): string
    {
        return match ($unit->via) {
            ViaPenjualan::RS => self::daftar([
                'Nama PT/RS' => $unit->customer_id,
                'No. Invoice' => $unit->no_invoice,
                'Nilai Invoice' => $unit->nilai_invoice,
            ]),
            ViaPenjualan::Regular => self::daftar([
                'PPN 11%' => $unit->nilai_ppn_11_reg,
                'Total Transfer' => $unit->total_ditransfer_reg,
            ]),
            ViaPenjualan::Donasi => self::daftar([
                'Donasi ke Dokter' => $unit->ke_dokter_siapa,
                'Harga Dibayar' => $unit->harga_yang_dibayar,
            ]),
            default => 'Jenis penjualan belum dipilih',
        };
    }

    /**
     * @param  array<string, mixed>  $kolom
     */
    private static function daftar(array $kolom): string
    {
        $kosong = array_keys(array_filter(
            $kolom,
            fn (mixed $nilai): bool => $nilai === null || $nilai === '',
        ));

        return $kosong === []
            ? 'Lengkap'
            : 'Isi: '.implode(', ', $kosong);
    }
}
