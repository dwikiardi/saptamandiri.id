<?php

namespace App\Filament\Resources\BufferStocks;

use App\Enums\GudangTipe;
use App\Enums\Role;
use App\Filament\Resources\BufferStocks\Pages\ListBufferStocks;
use App\Filament\Resources\BufferStocks\Tables\BufferStocksTable;
use App\Models\Barang;
use App\Models\BufferStock;
use App\Models\Gudang;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Gudang Buffer Stock — SATU BARIS PER BARANG; rincian ukuran lewat tombol [+].
 *
 * Model resource ini `Barang`, bukan `BufferStock`: baris yang dibaca operator
 * adalah barangnya (satu kode = satu baris, sama dengan sheet Excel), sedangkan
 * angka stoknya dihitung dari baris `buffer_stocks` lewat subquery di
 * BufferStocksTable::applyRingkasanSelect(). Baris stok per ukuran tetap ada dan
 * tetap yang ditulis saat barang masuk — ia yang muncul di detail expand.
 *
 * Halaman ini GUDANG TRANSIT: barang sudah datang dari pabrik tetapi belum
 * disebar ke cabang, jadi belum punya Kode GB dan belum dihitung sebagai aset
 * siap edar.
 *
 * Hak akses:
 * 1. Melihat       → super admin, admin (finance), supervisor, staff gudang.
 * 2. Mengubah stok → super admin dan supervisor saja; aksinya per ukuran,
 *                    di dalam detail expand.
 * 3. Menghapus     → tidak ada.
 */
class BufferStockResource extends Resource
{
    protected static ?string $model = Barang::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static string|\UnitEnum|null $navigationGroup = null;

    protected static ?string $navigationLabel = 'Gudang Buffer Stock';

    protected static ?string $modelLabel = 'Barang Buffer';

    protected static ?string $pluralModelLabel = 'Gudang Buffer Stock';

    protected static ?int $navigationSort = 1;

    protected static ?string $slug = 'stok-buffer';

    public static function table(Table $table): Table
    {
        return BufferStocksTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    /**
     * Query baris induk: barang, dipersempit ke yang punya varian aktif, lalu
     * diberi kolom ringkasan (SUM stok per jenis + harga varian pertama).
     */
    public static function getEloquentQuery(): Builder
    {
        $gudangId = request()->integer('tableFilters.gudang_id.value') ?: null;

        // Materialisasikan stok 0 sebelum query (idempoten): barang baru yang
        // belum pernah menerima stok tetap muncul dengan angka 0, bukan hilang.
        if ($gudangId !== null) {
            BufferStock::pastikanBarisGudang($gudangId);
        } else {
            foreach (Gudang::query()->where('tipe', GudangTipe::Buffer)->where('aktif', true)->pluck('id') as $id) {
                BufferStock::pastikanBarisGudang((int) $id);
            }
        }

        return BufferStocksTable::applyRingkasanSelect(
            Barang::query()->where('aktif', true),
            $gudangId,
        );
    }

    /**
     * Total pcs seluruh buffer — pengingat tetap berapa barang yang menumpuk
     * di transit.
     */
    public static function getNavigationBadge(): ?string
    {
        $total = (int) BufferStock::query()->sum('qty');

        return $total > 0 ? number_format($total) : null;
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBufferStocks::route('/'),
        ];
    }

    public static function canViewAny(): bool
    {
        return static::bolehKerjaBuffer();
    }

    public static function canView(Model $record): bool
    {
        return static::bolehKerjaBuffer();
    }

    /**
     * Baris stok TIDAK dibuat lewat form CRUD — hanya lewat aksi "Barang
     * Masuk" yang menulis riwayat auditnya sekalian.
     */
    public static function canCreate(): bool
    {
        return false;
    }

    public static function canEdit(Model $record): bool
    {
        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return false;
    }

    public static function canDeleteAny(): bool
    {
        return false;
    }

    /**
     * Boleh MELIHAT halaman buffer: super admin, admin (finance), supervisor,
     * dan staff gudang.
     */
    public static function bolehKerjaBuffer(): bool
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return false;
        }

        return $user->bolehLihatSemua()
            || in_array($user->role, [Role::Admin, Role::Gudang, Role::Supervisor], true);
    }

    /**
     * Boleh MENGUBAH angka stok: super admin dan supervisor saja.
     */
    public static function bolehUbahStok(): bool
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return false;
        }

        return $user->bolehLihatSemua() || $user->role === Role::Supervisor;
    }
}
