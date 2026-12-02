<?php

namespace App\Filament\Resources\BufferStocks\Tables;

use App\Enums\GudangTipe;
use App\Models\Barang;
use App\Models\BarangVarian;
use App\Models\BufferStock;
use App\Models\Gudang;
use App\Support\Rupiah;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Tibras\ExpandableTable\Actions\ExpandAction;

/**
 * Daftar Gudang Buffer Stock — SATU BARIS PER BARANG (bukan per ukuran).
 *
 * Baris induk membawa angka yang dipakai untuk keputusan pembelian: jumlah
 * stok dijumlahkan per jenis RT/LT/Univ di semua size; nilai aset dihitung
 * dari total stok × harga unit master. Baris detail (ExpandAction) membawa
 * baris stok per ukuran, ambang, dan status tiap ukuran.
 */
class BufferStocksTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->poll('10s')
            ->defaultSort(fn (Builder $query, string $direction): Builder => $query->orderBy('barangs.nama', $direction))
            ->recordActions([
                ExpandAction::make()
                    ->detailComponent(\App\Filament\Tables\BufferStockVarianTable::class)
                    ->tooltip('Lihat rincian ukuran'),
            ], \Filament\Tables\Enums\RecordActionsPosition::BeforeColumns)
            ->columns([
                TextColumn::make('urut')
                    ->label('No')
                    ->rowIndex()
                    ->alignCenter()
                    ->color('gray'),
                TextColumn::make('namaBarang')
                    ->label('Kode — Nama Barang')
                    ->state(fn (Barang $record): string => self::kodeNama($record))
                    ->searchable(query: fn (Builder $query, string $search): Builder => $query
                        ->where(fn (Builder $q) => $q
                            ->where('barangs.nama', 'like', "%{$search}%")
                            ->orWhere('barangs.keterangan', 'like', "%{$search}%")))
                    ->sortable(query: fn (Builder $query, string $direction): Builder => $query->orderBy('barangs.nama', $direction))
                    ->weight('bold')
                    ->wrap(),
                TextColumn::make('brand')
                    ->label('Brand')
                    ->badge()
                    ->color('gray')
                    ->placeholder('—')
                    ->toggleable(),
                // Satu kolom ringkasan per jenis (RT/LT/Univ): "35 / 0 / 0".
                // Angka aslinya tetap subquery terpisah (sum_rt/sum_lt/sum_univ)
                // supaya masing-masing masih bisa dipakai sebagai kolom sortir
                // tersembunyi tanpa menghitung ulang.
                TextColumn::make('ringkas_jenis')
                    ->label('Stock RT / LT / Univ (pcs)')
                    ->state(fn (Barang $record): string => sprintf(
                        '%d / %d / %d',
                        (int) $record->sum_rt,
                        (int) $record->sum_lt,
                        (int) $record->sum_univ,
                    ))
                    ->alignEnd(),
                TextColumn::make('sum_qty')
                    ->label('Total Stock (pcs)')
                    ->numeric()
                    ->alignEnd()
                    ->weight('bold')
                    ->sortable(),
                // Penanda untuk baris induk: kalau di antara ukuran ada yang
                // menipis/warning, operator tidak perlu membuka tiap barang
                // untuk menemukannya. Angka = jumlah UKURAN (varian) yang
                // berstatus itu, bukan jumlah gudang × ukuran — satu ukuran
                // yang tipis di satu gudang tetap satu.
                TextColumn::make('status_ringkas')
                    ->label('Status Stock')
                    ->state(function (Barang $record): string {
                        $tipis = (int) ($record->jml_tipis ?? 0);
                        $warning = (int) ($record->jml_warning ?? 0);

                        return match (true) {
                            $tipis > 0 && $warning > 0 => "{$tipis} tipis · {$warning} warning",
                            $tipis > 0 => "{$tipis} tipis",
                            $warning > 0 => "{$warning} warning",
                            default => 'Aman',
                        };
                    })
                    ->badge()
                    ->color(fn (Barang $record): string => match (true) {
                        (int) ($record->jml_tipis ?? 0) > 0 => 'danger',
                        (int) ($record->jml_warning ?? 0) > 0 => 'warning',
                        default => 'success',
                    })
                    ->alignCenter(),

                // Total stock × harga beli pabrik per pcs (USD).
                TextColumn::make('aset_beli_pabrik')
                    ->label('Beli Pabrik ($)')
                    ->state(fn (Barang $record): string => '$ '.number_format((float) ($record->ringkasan_beli_pabrik ?? 0) * (int) $record->sum_qty, 2, '.', ','))
                    ->alignEnd(),
                TextColumn::make('aset_pricelist')
                    ->label('Pricelist')
                    ->state(fn (Barang $record): string => Rupiah::format((float) ($record->ringkasan_pricelist ?? 0) * (int) $record->sum_qty))
                    ->alignEnd(),
                TextColumn::make('aset_setor')
                    ->label('Setor SMI')
                    ->state(fn (Barang $record): string => Rupiah::format((float) ($record->ringkasan_setor_smi ?? 0) * (int) $record->sum_qty))
                    ->alignEnd()
                    ->toggleable(),
                TextColumn::make('aset_pokok')
                    ->label('Harga Pokok')
                    ->state(fn (Barang $record): string => Rupiah::format((float) ($record->ringkasan_harga_pokok ?? 0) * (int) $record->sum_qty))
                    ->alignEnd(),
                TextColumn::make('aset_profit')
                    ->label('Potensi Profit SMI')
                    ->state(fn (Barang $record): string => Rupiah::format((float) ($record->ringkasan_profit_smi ?? 0) * (int) $record->sum_qty))
                    ->alignEnd()
                    ->weight('bold')
                    ->color('success'),
            ])
            ->recordUrl(null)
            ->filters([
                SelectFilter::make('gudang_id')
                    ->label('Gudang Buffer')
                    ->options(fn (): array => Gudang::query()
                        ->where('tipe', GudangTipe::Buffer)
                        ->orderBy('nama')
                        ->pluck('nama', 'id')
                        ->all()),
                SelectFilter::make('brand')
                    ->label('Brand')
                    ->options(fn (): array => Barang::query()
                        ->whereNotNull('brand')
                        ->distinct()
                        ->orderBy('brand')
                        ->pluck('brand', 'brand')
                        ->all()),
            ]);
    }

    /**
     * "MAF0002 - AFO Leaf Spring": kode diambil dari potongan keterangan
     * sebelum " - ", nama dari `nama` TANPA awalan brand (brand punya kolom
     * sendiri di tabel; mencampurnya membuat kolom Kode — Nama sama sekali
     * duplikat Brand). Bila nama tidak berawalan brand, dipakai apa adanya.
     */
    public static function kodeNama(Barang $barang): string
    {
        $kode = filled($barang->keterangan) && str_contains($barang->keterangan, ' - ')
            ? trim(explode(' - ', $barang->keterangan)[0])
            : ($barang->keterangan ?? '');

        $nama = trim((string) $barang->nama);
        $brand = trim((string) $barang->brand);

        if ($brand !== '' && str_starts_with($nama, $brand.' ')) {
            $nama = trim(substr($nama, strlen($brand) + 1));
        }

        return trim(($kode !== '' ? $kode.' - ' : '').$nama);
    }

    /**
     * Agregat stok induk. Bila filter gudang aktif, jumlah sesuai gudang yang
     * dipilih; selain itu hitung lintas semua gudang buffer.
     */
    public static function applyRingkasanSelect(Builder $query, ?int $gudangId = null): Builder
    {
        $sum = fn (string $tipe) => fn ($sub) => $sub
            ->selectRaw('COALESCE(SUM(bs.qty), 0)')
            ->from('buffer_stocks as bs')
            ->join('barang_varians as bv', 'bv.id', '=', 'bs.barang_varian_id')
            ->whereColumn('bs.barang_id', 'barangs.id')
            ->where('bv.tipe_excel', $tipe)
            ->when($gudangId !== null, fn ($q) => $q->where('bs.gudang_id', $gudangId));

        $first = fn (string $column) => fn ($sub) => $sub
            ->select("barang_varians.{$column}")
            ->from('barang_varians')
            ->whereColumn('barang_varians.barang_id', 'barangs.id')
            ->where('barang_varians.aktif', true)
            ->orderBy('barang_varians.id')
            ->limit(1);

        // Status dihitung per varian setelah menjumlah qty lintas gudang
        // (atau hanya gudang terpilih). Hindari menghitung varian yang sama
        // berkali-kali bila saldonya tersebar di beberapa gudang.
        $statusCount = fn (string $operator, string $ambang, string $kecuali = '') => fn ($sub) => $sub
            ->selectRaw('COUNT(*)')
            ->from('barang_varians as bv')
            ->leftJoinSub(
                BufferStock::query()
                    ->selectRaw('barang_varian_id, SUM(qty) as qty')
                    ->when($gudangId !== null, fn ($q) => $q->where('gudang_id', $gudangId))
                    ->groupBy('barang_varian_id'),
                'stok_varian',
                'stok_varian.barang_varian_id', '=', 'bv.id',
            )
            ->whereColumn('bv.barang_id', 'barangs.id')
            ->where('bv.aktif', true)
            ->whereRaw("COALESCE(stok_varian.qty, 0) {$operator} bv.{$ambang}")
            ->when($kecuali !== '', fn ($q) => $q->whereRaw($kecuali));

        return $query
            ->select('barangs.*')
            ->selectSub($sum('RT'), 'sum_rt')
            ->selectSub($sum('LT'), 'sum_lt')
            ->selectSub($sum('Univ'), 'sum_univ')
            ->selectSub(function ($sub) use ($gudangId): void {
                $sub->selectRaw('COALESCE(SUM(qty), 0)')
                    ->from('buffer_stocks')
                    ->whereColumn('barang_id', 'barangs.id')
                    ->when($gudangId !== null, fn ($q) => $q->where('gudang_id', $gudangId));
            }, 'sum_qty')
            ->selectSub($statusCount('<=', 'stock_tipis'), 'jml_tipis')
            // "Warning" dihitung di luar yang sudah "tipis": qty tipis juga
            // memenuhi syarat warning, jadi tanpa pengecualian angkanya
            // dobel-hitung dan terbaca seolah ada lebih banyak masalah.
            ->selectSub(
                $statusCount('<=', 'stock_warning', 'COALESCE(stok_varian.qty, 0) > bv.stock_tipis'),
                'jml_warning',
            )
            ->selectSub($first('price_list'), 'ringkasan_pricelist')
            ->selectSub($first('setor_smi'), 'ringkasan_setor_smi')
            ->selectSub($first('harga_pokok'), 'ringkasan_harga_pokok')
            ->selectSub($first('harga_beli_usd'), 'ringkasan_beli_pabrik')
            ->selectSub($first('profit_smi'), 'ringkasan_profit_smi');
    }
}
