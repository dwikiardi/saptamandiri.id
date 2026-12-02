<?php

namespace App\Filament\Tables;

use App\Enums\GudangTipe;
use App\Models\BarangVarian;
use App\Models\BufferStock;
use App\Models\Gudang;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Tibras\ExpandableTable\Contracts\HasExpandedTable;

/**
 * Detail per ukuran pada baris induk yang di-expand.
 *
 * Stok tipis/warning/aman dan status diterapkan per ukuran (varian), sehingga
 * stock RT/S=6 bisa merah walaupun total semua size RT masih tinggi.
 * Kolom aset/profit uang sengaja tidak ada di detail; nilai agregat ada induk.
 */
class BufferStockVarianTable implements HasExpandedTable
{
    public function table(Table $table, Model $record): Table
    {
        $gudangId = (int) request()->input('tableFilters.gudang_id.value', 0) ?: null;

        return $table
            ->query(BufferStock::query()
                ->where('barang_id', $record->getKey())
                ->when($gudangId, fn (Builder $query) => $query->where('gudang_id', $gudangId))
                ->with(['varian', 'gudang']))
            ->columns([
                TextColumn::make('varian.tipe_excel')
                    ->label('RT / LT / Univ')
                    ->badge()
                    ->color('gray')
                    ->alignCenter(),
                TextColumn::make('varian.size')
                    ->label('Size')
                    ->alignCenter(),
                TextColumn::make('qty')
                    ->label('Stock Saat Ini (pcs)')
                    ->numeric()
                    ->alignEnd()
                    ->weight('bold'),
                TextColumn::make('status_stock')
                    ->label('Status Stock')
                    ->state(fn (BufferStock $stock): string => BarangVarian::labelStatus(
                        (int) $stock->qty,
                        (int) ($stock->varian?->stock_tipis ?? 0),
                        (int) ($stock->varian?->stock_warning ?? 0),
                    ))
                    ->badge()
                    ->color(fn (BufferStock $stock): string => BarangVarian::warnaStatus(
                        (int) $stock->qty,
                        (int) ($stock->varian?->stock_tipis ?? 0),
                        (int) ($stock->varian?->stock_warning ?? 0),
                    ))
                    ->alignCenter(),
                TextColumn::make('gudang.nama')
                    ->label('Gudang')
                    ->badge()
                    ->color('gray')
                    ->alignCenter(),
            ])
            ->defaultSort(fn (Builder $query, string $direction): Builder => $query
                // Jenis mengikuti urutan sheet (RT → LT → Univ), bukan abjad;
                // di dalamnya ukuran mengikuti urutan badan.
                ->orderByRaw(self::orderJenis()." {$direction}")
                ->orderByRaw(self::orderUkuran()." {$direction}"))
            ->filters([
                SelectFilter::make('gudang_id')
                    ->label('Gudang Buffer')
                    ->options(fn (): array => Gudang::query()
                        ->where('tipe', GudangTipe::Buffer)
                        ->orderBy('nama')
                        ->pluck('nama', 'id')
                        ->all()),
            ])
            ->recordActions([])
            ->toolbarActions([])
            ->paginated([10, 25, 50]);
    }

    /**
     * Ekspresi SQL pengurut ukuran: XS → S → M → L → XL → 2XL → 3XL → 4XL →
     * 5XL, lalu ukuran angka (7…14 inch) menaik, lalu sisanya (All Size,
     * REGULAR, LARGE, LT/RT) paling bawah.
     *
     * Abjad tidak dipakai karena urutannya salah untuk ukuran badan ("XL"
     * jatuh sebelum "S"). Dipasang sebagai subquery karena query detail hanya
     * menyentuh `buffer_stocks`, bukan `barang_varians`.
     */
    public static function orderUkuran(): string
    {
        $peta = [
            'xs' => 10, 's' => 20, 'm' => 30, 'l' => 40, 'xl' => 50,
            '2xl' => 60, '3xl' => 70, '4xl' => 80, '5xl' => 90,
        ];

        $case = 'CASE LOWER(bv2.`size`)';
        foreach ($peta as $kode => $urutan) {
            $case .= " WHEN '{$kode}' THEN {$urutan}";
        }
        $case .= " WHEN 'all size' THEN 300 WHEN 'all' THEN 300 ELSE 250 END";

        return '(SELECT '.$case.' FROM barang_varians bv2 WHERE bv2.id = buffer_stocks.barang_varian_id)';
    }

    /**
     * Ekspresi SQL pengurut jenis (RT → LT → Univ), sesuai urutan sheet Excel.
     * Jenis lain (null/kosong) jatuh ke belakang.
     */
    public static function orderJenis(): string
    {
        $peta = ['RT' => 10, 'LT' => 20, 'Univ' => 30];

        $case = 'CASE UPPER(bv2.`tipe_excel`)';
        foreach ($peta as $kode => $urutan) {
            $case .= " WHEN '{$kode}' THEN {$urutan}";
        }

        return '(SELECT '.$case.' ELSE 100 END FROM barang_varians bv2 WHERE bv2.id = buffer_stocks.barang_varian_id)';
    }
}
