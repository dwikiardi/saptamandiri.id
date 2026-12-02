<?php

namespace App\Filament\Tables;

use App\Enums\GudangTipe;
use App\Enums\StatusUnit;
use App\Models\Gudang;
use App\Models\Unit;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Tibras\ExpandableTable\Contracts\HasExpandedTable;

/**
 * Detail baris rekap nasional — SATU BARIS PER GRUP (jenis + size + gudang).
 *
 * Bentuk yang diminta klien: kepala tabel
 * "Kode — Nama Barang | RT/LT/Univ | Size | Total Stock | Posisi",
 * sehingga saat baris induk diklik langsung terbaca mis.
 * "3 pcs di BALI, RT, size S" dan "2 pcs di JOGJA, RT, size S" sebagai baris
 * terpisah. Angka per jenis (3/2/0) di baris induk tetap tidak terganggu.
 */
class SiapEdarUnitTable implements HasExpandedTable
{
    public function table(Table $table, Model $record): Table
    {
        $gudangId = (int) request()->input('tableFilters.gudang_id.value', 0) ?: null;

        // Satu unit = satu pcs, jadi COUNT(*) per grup = qty baris itu.
        // `MIN(units.id)` jadi kunci baris untuk wire:key Filament.
        $query = Unit::query()
            ->with(['barang', 'gudang'])
            ->where('units.status', StatusUnit::Ready)
            ->whereIn('units.gudang_id', Gudang::query()->where('tipe', GudangTipe::SiapEdar)->select('id'))
            ->when($gudangId !== null, fn (Builder $q) => $q->where('units.gudang_id', $gudangId))
            ->where('units.barang_id', $record->getKey());

        $query
            ->selectRaw('MIN(units.id) as id')
            ->addSelect(['units.rt_lt_univ', 'units.size', 'units.gudang_id', 'units.barang_id'])
            ->selectRaw('COUNT(*) as qty_grup')
            ->groupBy('units.barang_id', 'units.rt_lt_univ', 'units.size', 'units.gudang_id');

        return $table
            ->query($query)
            ->columns([
                TextColumn::make('identitas_barang')
                    ->label('Kode — Nama Barang')
                    ->state(fn (Unit $unit): string => self::identitasBarang($unit))
                    ->searchable(query: fn (Builder $q, string $search): Builder => $q
                        ->where(fn (Builder $s) => $s
                            ->where('units.kode_gb', 'like', "%{$search}%")
                            ->orWhere('units.rt_lt_univ', 'like', "%{$search}%")
                            ->orWhere('units.size', 'like', "%{$search}%")
                            ->orWhereHas('barang', fn (Builder $b) => $b
                                ->where('nama', 'like', "%{$search}%")
                                ->orWhere('keterangan', 'like', "%{$search}%"))
                            ->orWhereHas('gudang', fn (Builder $g) => $g->where('nama', 'like', "%{$search}%"))))
                    ->weight('bold')
                    ->copyable()
                    ->wrap(),
                TextColumn::make('rt_lt_univ')
                    ->label('RT / LT / Univ')
                    ->badge()
                    ->color('gray')
                    ->placeholder('—')
                    ->alignCenter(),
                TextColumn::make('size')
                    ->label('Size')
                    ->placeholder('—')
                    ->alignCenter(),
                TextColumn::make('qty_grup')
                    ->label('Total Stock (pcs)')
                    ->numeric()
                    ->weight('bold')
                    ->alignEnd(),
                TextColumn::make('gudang.nama')
                    ->label('Posisi')
                    ->state(fn (Unit $unit): string => mb_strtoupper(trim((string) $unit->gudang?->nama)))
                    ->badge()
                    ->color('gray')
                    ->alignCenter(),
            ])
            ->defaultSort(fn (Builder $query, string $direction): Builder => $query
                ->orderByRaw(self::orderJenis()." {$direction}")
                ->orderByRaw(self::orderUkuran()." {$direction}")
                ->orderBy('units.gudang_id', $direction))
            ->recordActions([])
            ->toolbarActions([])
            ->paginated([10, 25, 50]);
    }

    /**
     * "MAF0002 - AFO Leaf Spring" — kode dari `barangs.keterangan` (token
     * sebelum " - "), sama seperti tabel lain. Brand tidak diulang karena
     * nama master sering sudah diawali brand.
     */
    public static function identitasBarang(Unit $unit): string
    {
        $keterangan = (string) ($unit->barang?->keterangan ?? '');
        $kode = str_contains($keterangan, ' - ')
            ? trim(explode(' - ', $keterangan)[0])
            : trim($keterangan);

        $nama = trim((string) $unit->barang?->nama);
        $brand = trim((string) $unit->barang?->brand);

        if ($brand !== '' && str_starts_with($nama, $brand.' ')) {
            $nama = trim(substr($nama, strlen($brand) + 1));
        }

        return trim(($kode !== '' ? $kode.' - ' : '').$nama);
    }

    /**
     * Urutan jenis mengikuti sheet Excel (RT → LT → Univ), bukan abjad.
     */
    protected static function orderJenis(): string
    {
        return "CASE UPPER(units.rt_lt_univ) WHEN 'RT' THEN 10 WHEN 'LT' THEN 20 WHEN 'UNIV' THEN 30 ELSE 100 END";
    }

    /**
     * Urutan ukuran badan: XS → S → M → L → XL → 2XL … (abjad menaruh "XL"
     * sebelum "S"), lalu angka inci, lalu sisanya paling bawah.
     */
    protected static function orderUkuran(): string
    {
        $peta = ['xs' => 10, 's' => 20, 'm' => 30, 'l' => 40, 'xl' => 50, '2xl' => 60, '3xl' => 70, '4xl' => 80, '5xl' => 90];

        $case = 'CASE LOWER(units.size)';
        foreach ($peta as $kode => $urutan) {
            $case .= " WHEN '{$kode}' THEN {$urutan}";
        }
        $case .= " WHEN 'all size' THEN 300 WHEN 'all' THEN 300 ELSE 250 END";

        return $case;
    }
}
