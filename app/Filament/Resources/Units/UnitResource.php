<?php

namespace App\Filament\Resources\Units;

use App\Enums\Role;
use App\Enums\StatusUnit;
use App\Filament\Resources\Units\Pages\CreateUnit;
use App\Filament\Resources\Units\Pages\EditUnit;
use App\Filament\Resources\Units\Pages\ListUnits;
use App\Filament\Resources\Units\Schemas\UnitForm;
use App\Enums\StatusPembayaran;
use App\Filament\Resources\Units\Tables\UnitsTable;
use App\Models\Unit;
use App\Models\User;
use App\Support\MenuAkses;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * Ledger aset — halaman kerja utama (Plan §1.2 & §4).
 *
 * Dua hal penting di sini:
 *
 * 1. `getEloquentQuery()` dibatasi lewat scope `untukPengguna()`. Role `gudang`
 *    hanya melihat aset gudangnya sendiri — termasuk saat URL halaman ubah
 *    diketik langsung, karena record-nya di-resolve dari query yang sama.
 * 2. `canDelete()` admin-only. Staff gudang boleh mencatat & menandai terjual,
 *    tapi tidak boleh menghapus jejak aset.
 */
class UnitResource extends Resource
{
    protected static ?string $model = Unit::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedArchiveBox;

    protected static string|\UnitEnum|null $navigationGroup = 'Gudang & Stok';

    protected static ?string $navigationLabel = 'Stock Gudang Siap Edar PerArea';

    protected static ?string $modelLabel = 'Unit Siap Edar';

    protected static ?string $pluralModelLabel = 'Stock Gudang Siap Edar PerArea';

    protected static ?int $navigationSort = 3;

    public static function form(Schema $schema): Schema
    {
        return UnitForm::configure($schema);
    }

    public static function getRelations(): array
    {
        return [
            \App\Filament\Resources\Units\RelationManagers\MutasiRelationManager::class,
        ];
    }

    /**
     * Eager load relasi yang dipakai kolom tabel supaya tidak N+1.
     */
    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['barang', 'varian', 'gudang', 'marketing', 'customer'])
            ->untukPengguna();
    }

    /**
     * Menyaring HANYA daftar tabel (ListUnits) — bukan halaman edit/detail:
     * "Sdh transfer" = transfer selesai (regular/RS terverifikasi, donasi
     * dilengkapi) → barang keluar dari stok siap edar, sama seperti di sheet:
     * hilang dari PerArea maupun Nasional.
     */
    public static function table(Table $table): Table
    {
        return UnitsTable::configure($table)
            ->modifyQueryUsing(fn (Builder $query): Builder => self::tanpaSudahTransfer($query));
    }

    /**
     * Badge jumlah unit yang menunggu diproses admin — pengingat harian admin.
     */
    public static function getNavigationBadge(): ?string
    {
        // Hitungan yang sama dengan isi tabel: kalau badge bilang 1, barisnya
        // harus ada 1. Badge yang menghitung unit yang sudah transfer bikin
        // angka nyangkut di menu yang daftarnya kosong.
        $jumlah = self::tanpaSudahTransfer(static::getModel()::query()->untukPengguna())
            ->whereIn('status', [StatusUnit::Terjual, StatusUnit::MenungguAdmin])
            ->count();

        return $jumlah > 0 ? (string) $jumlah : null;
    }

    /**
     * Satu definisi "barang siap edar yang masih dihitung", dipakai tabel dan
     * badge supaya angkanya tidak mungkin berbeda dari barisnya.
     */
    private static function tanpaSudahTransfer(Builder $query): Builder
    {
        return $query->where(fn (Builder $q) => $q
            ->whereNull('status_pembayaran')
            ->orWhere('status_pembayaran', '!=', StatusPembayaran::SudahTransfer->value));
    }

    public static function getNavigationBadgeColor(): ?string
    {
        return 'warning';
    }

    public static function getPages(): array
    {
        return [
            'index' => ListUnits::route('/'),
            'create' => CreateUnit::route('/create'),
            'edit' => EditUnit::route('/{record}/edit'),
        ];
    }

    /**
     * Role yang bekerja dengan aset: admin, supervisor, dan staff gudang.
     *
     * `marketing` ikut MELIHAT (read-only) — klien minta sales bisa lihat
     * barang gudang siap edar dan alur selanjutnya, tapi tidak boleh
     * mengelolanya. Pintu ubah (`canEdit`) tetap di belakang `bolehKerjaAset()`.
     */
    public static function canViewAny(): bool
    {
        $user = auth()->user();

        return $user instanceof User && (
            static::bolehKerjaAset()
            || $user->role === Role::Marketing
            || MenuAkses::boleh($user, 'Gudang Siap Edar')
        );
    }

    /**
     * Menambah unit baru = kerja gudang. Marketing tidak.
     *
     * Ditutup: satu-satunya jalur sah membuat unit adalah PengambilanBuffer
     * (form Pengambilan Barang), yang sekaligus memotong stok buffer dan
     * menulis mutasi. Form manual akan melahirkan unit tanpa jejak audit.
     */
    public static function canCreate(): bool
    {
        return false;
    }

    /**
     * Staff gudang boleh mengoreksi data unit di gudangnya (record-nya sudah
     * di-scope, jadi unit gudang lain tidak bisa dibuka).
     */
    public static function canEdit(Model $record): bool
    {
        return static::bolehKerjaAset();
    }

    /**
     * Menghapus unit = menghapus jejak aset. Admin & supervisor saja.
     */
    public static function canDelete(Model $record): bool
    {
        return static::bolehLihatSemuaData();
    }

    public static function canDeleteAny(): bool
    {
        return static::bolehLihatSemuaData();
    }

    /**
     * Role yang bekerja dengan aset: admin, supervisor, dan staff gudang.
     *
     * Role `marketing` tidak melihat menu ini — nanti dia dapat dashboard
     * read-only miliknya sendiri (Plan §7b).
     *
     * `Role::Supervisor` masuk daftar karena supervisor gudang ikut mengurus
     * aset di lapangan (verifikasi massal, tandai terjual cadangan). Scoping
     * per gudang tetap berlaku lewat Unit::scopeUntukPengguna() — supervisor
     * tanpa `gudang_id` tidak melihat unit apa pun, bukan semuanya.
     */
    private static function bolehKerjaAset(): bool
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return false;
        }

        return $user->bolehLihatSemua() || in_array(
            $user->role,
            [Role::Gudang, Role::Supervisor],
            true
        );
    }

    private static function bolehLihatSemuaData(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->bolehLihatSemua();
    }
}
