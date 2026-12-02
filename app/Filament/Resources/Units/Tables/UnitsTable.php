<?php

namespace App\Filament\Resources\Units\Tables;

use App\Enums\GudangTipe;
use App\Enums\StatusPembayaran;
use App\Enums\StatusUnit;
use App\Enums\ViaPenjualan;
use App\Filament\Resources\Units\Actions\BatalkanTerjualBulkAction;
use App\Filament\Resources\Units\Actions\LengkapiStatusTerjualBulkAction;
use App\Filament\Resources\Units\Actions\TandaiTerjualBulkAction;
use App\Filament\Resources\Units\Actions\SetoranBulkAction;
use App\Models\Gudang;
use App\Models\Marketing;
use App\Models\Unit;
use App\Support\Rupiah;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\ExportAction;
use Filament\Forms\Components\TextInput;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Enums\FiltersLayout;
use Filament\Tables\Filters\Filter;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;

/**
 * Daftar unit di gudang siap edar — bentuknya mengikuti sheet
 * "Stock Gudang Siap Edar PerArea" di Excel klien: satu baris = satu unit fisik,
 * kolomnya persis urutan sheet (No, Tanggal Masuk, Kode Unik, Nama Barang,
 * RT/LT/Univ, Size, Brand, No. PO, Lot, Beli Pabrik ($), Pricelist, Setor SMI,
 * Harga Pokok, Potensi Profit, Blm/Sdh Terjual, Tgl Terjual, Marketing, Tim,
 * Regular/RS/Donasi, Blm/Sdh Transfer, Tgl Transfer ke SMI).
 *
 * Tidak ada kolom Gudang: halaman ini "per area", areanya dipilih lewat filter
 * Gudang Area — sama seperti Excel yang menyaring barisnya, bukan menambah kolom.
 *
 * Aksi per baris sengaja tidak ada (diganti centang + aksi massal di atas tabel).
 */
class UnitsTable
{
    /**
     * Pilihan "Riwayat Barang Terjual": 12 bulan terakhir (selalu ada isinya,
     * meski belum ada penjualan sama sekali) ditambah bulan lain yang pernah
     * punya penjualan, lalu "Belum Terjual".
     *
     * Sengaja TIDAK hanya dari data: di database yang belum punya unit terjual,
     * daftar berbasis data menyisakan "Semua" dan "Belum Terjual" saja, dan
     * dropdown-nya tampak rusak.
     *
     * @return array<string, string>
     */

    /**
     * Filter teks boleh diisi beberapa nilai sekaligus, dipisah koma.
     *
     * @return array<int, string>
     */
    protected static function pecahNilai(?string $teks): array
    {
        return collect(explode(',', (string) $teks))
            ->map(fn (string $v): string => trim($v))
            ->filter()
            ->values()
            ->all();
    }

    private static function opsiRiwayatTerjual(): array
    {
        $opsi = [];

        // 12 bulan terakhir, terbaru dulu.
        foreach (range(0, 11) as $mundur) {
            $bulan = now()->subMonths($mundur);
            $opsi[$bulan->format('Y-m')] = $bulan->translatedFormat('F Y');
        }

        // Bulan lain yang benar-benar punya penjualan (lebih tua dari 12 bulan)
        // tetap ditawarkan. Periode dihitung di PHP, bukan lewat fungsi tanggal
        // SQL: MariaDB dan SQLite tidak punya fungsi yang sama.
        Unit::query()
            ->whereNotNull('tgl_terjual')
            ->orderByDesc('tgl_terjual')
            ->pluck('tgl_terjual')
            ->each(function ($tanggal) use (&$opsi): void {
                $periode = Carbon::parse($tanggal)->format('Y-m');

                $opsi[$periode] ??= Carbon::parse($tanggal)->translatedFormat('F Y');
            });

        // Urutkan terbaru dulu setelah penggabungan.
        krsort($opsi);

        $opsi['belum_terjual'] = 'Belum Terjual';

        return $opsi;
    }

    public static function configure(Table $table): Table
    {
        return $table
            ->poll('30s')
            // Tabel ikut menyegar sendiri (30 detik) supaya status unit yang
            // diubah orang lain langsung terlihat tanpa reload manual.
            // CATATAN: tabel ini membuka modal form (aksi massal). Jangan
            // turunkan interval terlalu agresif — polling yang terlalu sering
            // berisiko mengganggu isian modal.
            ->defaultSort('tanggal_masuk', 'desc')
            ->columns([
                TextColumn::make('urut')
                    ->label('No')
                    ->rowIndex()
                    ->alignCenter()
                    ->color('gray'),
                TextColumn::make('tanggal_masuk')
                    ->label('Tanggal Masuk')
                    ->date('d/m/Y')
                    ->sortable(),
                TextColumn::make('kode_gb')
                    ->label('Kode Unik')
                    ->searchable()
                    ->sortable()
                    ->weight('bold')
                    ->copyable(),
                TextColumn::make('gudang.cabang')
                    ->label('Cabang')
                    ->searchable()
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('barang.nama')
                    ->label('Nama Barang')
                    // "MAF0002 - AFO Leaf Spring": kode varian dulu, lalu namanya —
                    // bentuk yang dipakai sheet aslinya.
                    ->state(fn (Unit $record): string => trim(
                        ($record->varian?->kode_varian !== null ? $record->varian->kode_varian.' - ' : '')
                        .($record->barang?->nama ?? '')
                    ))
                    // whereHas, bukan `barangs.nama like`: query resource-nya
                    // tidak men-join tabel master, jadi kolom mentah akan gagal.
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query
                        ->where(fn (Builder $q) => $q
                            ->whereHas('barang', fn (Builder $b) => $b->where('nama', 'like', "%{$search}%"))
                            ->orWhereHas('varian', fn (Builder $v) => $v->where('kode_varian', 'like', "%{$search}%"))))
                    ->wrap()
                    ->weight('medium'),
                TextColumn::make('rt_lt_univ')
                    ->label('RT / LT / Univ')
                    ->badge()
                    ->alignCenter()
                    ->placeholder('—'),
                TextColumn::make('size')
                    ->label('Size / All Size')
                    ->alignCenter()
                    ->placeholder('—'),
                TextColumn::make('brand')
                    ->label('Brand')
                    ->placeholder('—'),
                TextColumn::make('no_po_pabrik')
                    ->label('No. PO Pabrik')
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('lot_number')
                    ->label('Lot Number')
                    ->placeholder('—')
                    ->toggleable(),
                // Unit tidak menyimpan harga beli pabrik; nilainya milik master
                // varian (sama seperti rekap nasional).
                TextColumn::make('varian.harga_beli_usd')
                    ->label('Beli Pabrik ($)')
                    ->state(fn (Unit $record): string => $record->varian?->harga_beli_usd === null
                        ? '—'
                        : '$ '.number_format((float) $record->varian->harga_beli_usd, 2, '.', ','))
                    ->alignEnd()
                    ->toggleable(),
                TextColumn::make('price_list')
                    ->label('Pricelist')
                    ->state(fn (Unit $record): string => Rupiah::format($record->price_list))
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('setor_smi')
                    ->label('Setor SMI')
                    ->state(fn (Unit $record): string => Rupiah::format($record->setor_smi))
                    ->alignEnd()
                    ->sortable(),
                TextColumn::make('harga_pokok')
                    ->label('Harga Pokok')
                    ->state(fn (Unit $record): string => Rupiah::format($record->harga_pokok))
                    ->alignEnd()
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('profit_smi')
                    ->label('Potensi Profit SMI')
                    ->state(fn (Unit $record): string => Rupiah::format($record->profit_smi))
                    ->alignEnd()
                    ->weight('bold')
                    ->color('success')
                    ->sortable(),
                TextColumn::make('status_terjual')
                    ->label('Blm Terjual / Terjual')
                    ->badge()
                    ->state(fn (Unit $record): string => $record->status === StatusUnit::Ready ? 'blm terjual' : 'terjual')
                    ->color(fn (string $state): string => $state === 'terjual' ? 'success' : 'warning')
                    ->alignCenter(),
                TextColumn::make('tgl_terjual')
                    ->label('Tgl Terjual')
                    ->date('d/m/Y')
                    ->placeholder('—')
                    ->sortable(),
                TextColumn::make('marketing.nama')
                    ->label('Nama Marketing')
                    ->placeholder('—'),
                TextColumn::make('tim')
                    ->label('Tim')
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('via')
                    ->label('Regular / RS / Donasi')
                    ->badge()
                    ->placeholder('—')
                    ->alignCenter(),
                TextColumn::make('no_invoice')
                    ->label('No. Invoice')
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('status_pembayaran')
                    ->label('Blm Transfer / Sdh Transfer')
                    ->badge()
                    // Hanya dua nilai yang dikenal user: blm transfer / sdh transfer.
                    // Kosong = admin belum mengisi blok terjual (blm_diproses).
                    ->state(fn (Unit $record): ?string => match (true) {
                        $record->status_pembayaran === null => null,
                        $record->status_pembayaran === StatusPembayaran::BelumDiproses => null,
                        in_array($record->status_pembayaran, [
                            StatusPembayaran::SudahTransfer,
                            StatusPembayaran::MenungguVerifikasi,
                        ], true) => 'sdh transfer',
                        default => 'blm transfer',
                    })
                    ->color(fn (string $state): string => $state === 'sdh transfer' ? 'success' : 'warning')
                    ->alignCenter(),
                TextColumn::make('tgl_transfer_ke_smi')
                    ->label('Tgl Transfer ke SMI')
                    ->date('d/m/Y')
                    ->placeholder('—')
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('cabangDetail.nama_pasien')
                    ->label('Nama Pasien')
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('cabangDetail.nama_user')
                    ->label('Nama User')
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('cabangDetail.ekspedisi')
                    ->label('Nama Ekspedisi')
                    ->placeholder('—')
                    ->toggleable(),
                TextColumn::make('cabangDetail.ekspedisi_fee')
                    ->label('Ekspedisi Fee')
                    ->state(fn (Unit $record): string => $record->cabangDetail?->ekspedisi_fee === null ? '—' : Rupiah::format($record->cabangDetail->ekspedisi_fee))
                    ->alignEnd()
                    ->toggleable(),
                TextColumn::make('cabangDetail.harga_kejual')
                    ->label('Harga Jual')
                    ->state(fn (Unit $record): string => $record->cabangDetail?->harga_kejual === null ? '—' : Rupiah::format($record->cabangDetail->harga_kejual))
                    ->alignEnd()
                    ->sortable()
                    ->toggleable(),
                TextColumn::make('cabangDetail.user_fee')
                    ->label('Cabang')
                    ->state(fn (Unit $record): string => $record->cabangDetail?->user_fee === null ? '—' : Rupiah::format($record->cabangDetail->user_fee))
                    ->alignEnd()
                    ->toggleable(),
                TextColumn::make('cabangDetail.marketing_fee')
                    ->label('Marketing')
                    ->state(fn (Unit $record): string => $record->marketingFeeOtomatis() === null ? '—' : Rupiah::format($record->marketingFeeOtomatis()))
                    ->alignEnd()
                    ->toggleable(),
            ])
            // Filter tampil LANGSUNG di atas tabel, bukan disembunyikan di balik
            // ikon corong — persis blok filter di Excel-nya.
            // Bisa dilipat: tombol "Filter" di atas tabel menyembunyikan/
            // menampilkan seluruh panel filter.
            ->filtersLayout(FiltersLayout::AboveContentCollapsible)
            ->filters([
                // Dua filter blok atas di sheet.
                // Multi-pilih: satu dropdown berisi centang, boleh lebih dari satu.
                SelectFilter::make('gudang_id')
                    ->label('Gudang Area')
                    ->multiple()
                    ->options(fn (): array => Gudang::query()
                        ->where('tipe', GudangTipe::SiapEdar)
                        ->where('aktif', true)
                        ->orderBy('nama')
                        ->pluck('nama', 'id')
                        ->all()),
                SelectFilter::make('marketing_id')
                    ->label('Nama Marketing')
                    ->multiple()
                    ->options(fn (): array => Marketing::query()
                        ->where('aktif', true)
                        ->orderBy('nama')
                        ->pluck('nama', 'id')
                        ->all()),
                // Riwayat barang terjual per bulan+tahun — satu dropdown.
                SelectFilter::make('riwayat_terjual')
                    ->label('Riwayat Barang Terjual')
                    ->multiple()
                    ->options(fn (): array => self::opsiRiwayatTerjual())
                    ->query(function (Builder $query, array $data): Builder {
                        $nilai = array_values(array_filter((array) ($data['values'] ?? [])));

                        if ($nilai === []) {
                            return $query;
                        }

                        return $query->where(function (Builder $q) use ($nilai): void {
                            foreach ($nilai as $v) {
                                if ($v === 'belum_terjual') {
                                    $q->orWhereNull('tgl_terjual');

                                    continue;
                                }

                                [$tahun, $bulan] = array_map('intval', explode('-', (string) $v));

                                $q->orWhere(fn (Builder $x) => $x
                                    ->whereYear('tgl_terjual', $tahun)
                                    ->whereMonth('tgl_terjual', $bulan));
                            }
                        });
                    }),

                // --- Filter per kolom, HANYA yang ditandai "ada filter/shorter"
                // di Excel-nya (Kode Unik, Nama Barang, RT/LT/Univ, Size, blm/sdh
                // terjual, Regular/RS/Donasi). Menambah filter di kolom lain
                // membuat tabel ini menawarkan hal yang tidak ada di acuannya.
                Filter::make('kode_unik')
                    ->label('Kode Unik')
                    ->schema([
                        TextInput::make('value')->label('Kode Unik')->placeholder('mis. GB-1234, GB-1235'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $nilai = self::pecahNilai($data['value'] ?? null);

                        if ($nilai === []) {
                            return $query;
                        }

                        return $query->where(function (Builder $q) use ($nilai): void {
                            foreach ($nilai as $v) {
                                $q->orWhere('kode_gb', 'like', "%{$v}%");
                            }
                        });
                    })
                    ->indicateUsing(fn (array $data): ?string => filled($data['value'] ?? null) ? 'Kode Unik: '.$data['value'] : null),
                Filter::make('nama_barang')
                    ->label('Nama Barang')
                    ->schema([
                        TextInput::make('value')->label('Nama Barang')->placeholder('mis. AFO Leaf Spring, Sepatu'),
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $nilai = self::pecahNilai($data['value'] ?? null);

                        if ($nilai === []) {
                            return $query;
                        }

                        return $query->where(function (Builder $q) use ($nilai): void {
                            foreach ($nilai as $v) {
                                $q->orWhere(fn (Builder $s) => $s
                                    ->whereHas('barang', fn (Builder $b) => $b->where('nama', 'like', "%{$v}%"))
                                    ->orWhereHas('varian', fn (Builder $x) => $x->where('kode_varian', 'like', "%{$v}%")));
                            }
                        });
                    })
                    ->indicateUsing(fn (array $data): ?string => filled($data['value'] ?? null) ? 'Barang: '.$data['value'] : null),
                SelectFilter::make('rt_lt_univ')
                    ->label('RT / LT / Univ')
                    ->multiple()
                    ->options([
                        'RT' => 'RT',
                        'LT' => 'LT',
                        'Univ' => 'Univ',
                    ]),
                SelectFilter::make('size')
                    ->label('Size / All Size')
                    ->multiple()
                    ->options(fn (): array => Unit::query()
                        ->whereNotNull('size')
                        ->distinct()
                        ->orderBy('size')
                        ->pluck('size', 'size')
                        ->all()),
                SelectFilter::make('status_terjual')
                    ->label('Blm Terjual / Terjual')
                    ->multiple()
                    ->options([
                        'belum' => 'blm terjual',
                        'sudah' => 'terjual',
                        'admin' => 'menunggu Proses Admin',
                    ])
                    ->query(function (Builder $query, array $data): Builder {
                        $nilai = array_values(array_filter((array) ($data['values'] ?? [])));

                        if ($nilai === []) {
                            return $query;
                        }

                        return $query->where(function (Builder $q) use ($nilai): void {
                            foreach ($nilai as $v) {
                                match ($v) {
                                    'belum' => $q->orWhere('status', StatusUnit::Ready->value),
                                    'sudah' => $q->orWhere('status', '!=', StatusUnit::Ready->value),
                                    // Antrean kerja Admin/Finance: terjual tapi blok admin
                                    // belum diisi (termasuk RS yang menunggu invoice).
                                    'admin' => $q->orWhere(fn (Builder $x) => $x
                                        ->menungguIsianAdmin()),
                                    default => null,
                                };
                            }
                        });
                    }),
                SelectFilter::make('via')
                    ->label('Regular / RS / Donasi')
                    ->multiple()
                    ->options(ViaPenjualan::class),
            ])
            // Tanpa aksi per baris: semua aksi (Tandai Terjual dst) jadi BULK —
            // centang unitnya, lalu pilih aksinya di atas tabel.
            ->recordActions([])
            // Centang bertahan saat search/filter/ganti halaman. Default Filament
            // membersihkan centang tiap kali pencarian atau filter berubah.
            ->deselectAllRecordsWhenFiltered(false)

            ->toolbarActions([
                ExportAction::make()
                    ->label('Export')
                    ->exporter(\App\Filament\Exports\UnitExporter::class),
                BulkActionGroup::make([
                    TandaiTerjualBulkAction::make(),

                    // Antrean Admin/Finance: lengkapi blok penjualan (PPN,
                    // invoice RS) sebelum unit bisa ditagih ke sales. Aksinya
                    // hanya muncul untuk role verifikasi (gate di dalam aksi).
                    LengkapiStatusTerjualBulkAction::make(),

                    //Setoran admin: centang GB yang mutasinya sudah masuk.
                    SetoranBulkAction::make(),

                    BatalkanTerjualBulkAction::make(),

                    // Hapus aset = Super Admin saja (bolehLihatSemua).
                    // Tanpa gate eksplisit tombol ini muncul juga untuk
                    // gudang/supervisor karena DeleteBulkAction tidak membaca
                    // canDeleteAny() milik resource.
                    DeleteBulkAction::make()
                        ->visible(fn (): bool => Auth::user()?->bolehLihatSemua() ?? false),
                ]),
            ]);
    }
}
