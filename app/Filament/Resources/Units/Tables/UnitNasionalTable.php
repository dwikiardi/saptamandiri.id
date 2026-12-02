<?php

namespace App\Filament\Resources\Units\Tables;

use App\Enums\GudangTipe;
use App\Enums\StatusUnit;
use App\Models\Barang;
use App\Models\Gudang;
use App\Models\Unit;
use App\Support\Rupiah;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Tibras\ExpandableTable\Actions\ExpandAction;

/**
 * Rekap nasional Gudang Siap Edar — SATU BARIS PER BARANG (sheet
 * "Stock Gudang Siap Edar Nasional" di Excel).
 *
 * Baris induk = pertanyaan "berapa stok siap edar barang ini di seluruh gudang,
 * dan berapa nilainya". Uang dijumlahkan dari SNAPSHOT tiap unit
 * (`price_list`, `setor_smi`, `harga_pokok`, `profit_smi`), bukan dari master
 * varian: unit lama sudah terkunci harga saat dicatat, dan rekap nasional harus
 * menjumlahkan harga yang benar-benar menempel di barangnya. Harga beli pabrik
 * (USD) pengecualian — unit tidak menyimpan kolomnya, jadi diambil dari master
 * varian.
 *
 * Baris detail (ExpandAction) = rincian per unit: Kode GB, RT/LT/Univ, size,
 * gudang — bentuk "afo xxx - RT - 20 - Bali" yang diminta klien.
 */
class UnitNasionalTable
{
    public static function configure(Table $table): Table
    {
        return $table
            ->poll('30s')
            ->defaultSort(fn (Builder $query, string $direction): Builder => $query->orderBy('barangs.nama', $direction))
            ->recordActions([
                ExpandAction::make()
                    ->detailComponent(\App\Filament\Tables\SiapEdarUnitTable::class)
                    ->tooltip('Lihat rincian unit'),
            ], \Filament\Tables\Enums\RecordActionsPosition::BeforeColumns)
            ->recordUrl(null)
            ->columns([
                TextColumn::make('urut')
                    ->label('No')
                    ->rowIndex()
                    ->alignCenter()
                    ->color('gray'),
                TextColumn::make('namaBarang')
                    ->label('Kode — Nama Barang')
                    ->state(fn (Barang $record): string => \App\Filament\Resources\BufferStocks\Tables\BufferStocksTable::kodeNama($record))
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
                TextColumn::make('total_beli_usd')
                    ->label('Beli Pabrik ($)')
                    ->state(fn (Barang $record): string => '$ '.number_format((float) ($record->total_beli_usd ?? 0), 2, '.', ','))
                    ->alignEnd(),
                TextColumn::make('total_pricelist')
                    ->label('Pricelist')
                    ->state(fn (Barang $record): string => Rupiah::format((float) ($record->total_pricelist ?? 0)))
                    ->alignEnd(),
                TextColumn::make('total_setor')
                    ->label('Setor SMI')
                    ->state(fn (Barang $record): string => Rupiah::format((float) ($record->total_setor ?? 0)))
                    ->alignEnd()
                    ->toggleable(),
                TextColumn::make('total_pokok')
                    ->label('Harga Pokok')
                    ->state(fn (Barang $record): string => Rupiah::format((float) ($record->total_pokok ?? 0)))
                    ->alignEnd(),
                TextColumn::make('total_profit')
                    ->label('Potensi Profit SMI')
                    ->state(fn (Barang $record): string => Rupiah::format((float) ($record->total_profit ?? 0)))
                    ->alignEnd()
                    ->weight('bold')
                    ->color('success'),
            ])
            ->filters([
                SelectFilter::make('gudang_id')
                    ->label('Gudang Siap Edar')
                    ->options(fn (): array => Gudang::query()
                        ->where('tipe', GudangTipe::SiapEdar)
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
     * Query dasar unit siap edar, sudah dipersempit sesuai hak pengguna —
     * SATU tempat, dipakai baris induk maupun rincian expand, supaya angka
     * rekap tidak mungkin menjumlahkan unit yang tidak boleh dilihat.
     *
     * @return Builder<Unit>
     */
    public static function unitSiapEdar(?int $gudangId = null): Builder
    {
        return Unit::query()
            ->untukPengguna()
            ->where('status', StatusUnit::Ready)
            ->whereIn('gudang_id', Gudang::query()->where('tipe', GudangTipe::SiapEdar)->select('id'))
            ->when($gudangId !== null, fn (Builder $q) => $q->where('gudang_id', $gudangId));
    }

    /**
     * Kolom ringkasan baris induk. Setiap agregat memakai query dasar yang sama
     * dan hanya menambahkan kolom yang dijumlahkan — mengubah aturan scoping di
     * `unitSiapEdar()` otomatis ikut ke semua angka.
     */
    public static function applyRingkasanSelect(Builder $query, ?int $gudangId = null): Builder
    {
        $dasar = fn (): Builder => self::unitSiapEdar($gudangId)->whereColumn('units.barang_id', 'barangs.id');

        $jenis = fn (string $tipe): Builder => $dasar()
            ->where('units.rt_lt_univ', $tipe);

        return $query
            ->select('barangs.*')
            ->whereIn('barangs.id', $dasar()->select('units.barang_id'))
            ->selectSub($jenis('RT')->selectRaw('COUNT(*)'), 'sum_rt')
            ->selectSub($jenis('LT')->selectRaw('COUNT(*)'), 'sum_lt')
            ->selectSub($jenis('Univ')->selectRaw('COUNT(*)'), 'sum_univ')
            ->selectSub($dasar()->selectRaw('COUNT(*)'), 'sum_qty')
            ->selectSub($dasar()->join('barang_varians as bv', 'bv.id', '=', 'units.barang_varian_id')
                ->selectRaw('COALESCE(SUM(bv.harga_beli_usd), 0)'), 'total_beli_usd')
            ->selectSub($dasar()->selectRaw('COALESCE(SUM(units.price_list), 0)'), 'total_pricelist')
            ->selectSub($dasar()->selectRaw('COALESCE(SUM(units.setor_smi), 0)'), 'total_setor')
            ->selectSub($dasar()->selectRaw('COALESCE(SUM(units.harga_pokok), 0)'), 'total_pokok')
            ->selectSub($dasar()->selectRaw('COALESCE(SUM(units.profit_smi), 0)'), 'total_profit');
    }
}
