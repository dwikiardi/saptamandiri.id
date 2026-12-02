<?php

namespace App\Filament\Pages;

use App\Filament\Resources\Units\Tables\UnitNasionalTable;
use App\Models\Barang;
use App\Models\User;
use BackedEnum;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Concerns\InteractsWithTable;
use Filament\Tables\Contracts\HasTable;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * "Stock Gudang Siap Edar Nasional" — SATU BARIS PER BARANG, acuan sheet Excel
 * dengan nama yang sama.
 *
 * Halaman MANDIRI di app/Filament/Pages, bukan page tambahan di resource
 * UnitResource: Filament hanya mendaftarkan SATU menu sidebar per resource
 * (halaman `index`-nya), jadi tab/page kedua di resource tidak pernah muncul
 * di sidebar. Sebagai Page mandiri, menu sidebar-nya hidup sendiri.
 *
 * Angka uang dijumlahkan dari SNAPSHOT tiap unit (`price_list`, `setor_smi`,
 * `harga_pokok`, `profit_smi`), bukan dari master varian: unit lama sudah
 * terkunci harga saat dicatat. Harga beli pabrik ($) pengecualian — unit tidak
 * menyimpan kolomnya, jadi diambil dari master varian.
 *
 * Rincian per unit (Kode GB, RT/LT/Univ, Size, Gudang Area) lewat tombol [+].
 */
class StockGudangSiapEdarNasional extends Page implements HasTable
{
    use InteractsWithTable;

    protected string $view = 'filament.pages.stock-gudang-siap-edar-nasional';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTableCells;

    protected static string|\UnitEnum|null $navigationGroup = 'Gudang & Stok';

    protected static ?int $navigationSort = 4;

    protected static ?string $title = 'Stock Gudang Siap Edar Nasional';

    protected static ?string $navigationLabel = 'Stock Gudang Siap Edar Nasional';

    /**
     * Hak lihat mengikuti resource Gudang Siap Edar — marketing pun boleh
     * melihat (read-only), sama seperti di sana.
     */
    public static function canAccess(): bool
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return false;
        }

        return \App\Filament\Resources\Units\UnitResource::canViewAny();
    }

    public function table(Table $table): Table
    {
        return UnitNasionalTable::configure($table);
    }

    protected function getTableQuery(): ?Builder
    {
        $gudangId = (int) request()->input('tableFilters.gudang_id.value', 0) ?: null;

        return UnitNasionalTable::applyRingkasanSelect(
            Barang::query()->where('aktif', true),
            $gudangId,
        );
    }
}
