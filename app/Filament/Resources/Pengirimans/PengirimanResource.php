<?php

namespace App\Filament\Resources\Pengirimans;

use App\Enums\Role;
use App\Enums\StatusPengiriman;
use App\Filament\Resources\Pengirimans\Pages\CreatePengiriman;
use App\Filament\Resources\Pengirimans\Pages\ListPengirimans;
use App\Filament\Resources\Pengirimans\Pages\ViewPengiriman;
use App\Filament\Resources\Pengirimans\Tables\PengirimansTable;
use App\Models\Pengiriman;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

class PengirimanResource extends Resource
{
    protected static ?string $model = Pengiriman::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTruck;

    protected static string|\UnitEnum|null $navigationGroup = 'Gudang & Stok';

    protected static ?string $modelLabel = 'Pengiriman Ekspedisi';

    protected static ?string $pluralModelLabel = 'Pengiriman Ekspedisi';

    protected static ?string $navigationLabel = 'Pengiriman';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'pengiriman';

    /**
     * Menu Pengiriman Ekspedisi disembunyikan; alur kirim tetap jalan lewat
     * aksi Keluar Gudang. Hapus method ini kalau menunya mau dimunculkan lagi.
     */
    public static function shouldRegisterNavigation(): bool
    {
        return false;
    }

    public static function table(Table $table): Table
    {
        return PengirimansTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['gudang', 'customer', 'pencatat'])
            ->untukPengguna();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListPengirimans::route('/'),
            'create' => CreatePengiriman::route('/create'),
            'view' => ViewPengiriman::route('/{record}'),
        ];
    }

    public static function canViewAny(): bool
    {
        return static::bolehAkses();
    }

    public static function canCreate(): bool
    {
        return static::bolehAkses();
    }

    public static function canView($record): bool
    {
        return static::bolehAkses();
    }

    public static function canEdit($record): bool
    {
        return false;
    }

    public static function canDelete($record): bool
    {
        return false;
    }

    private static function bolehAkses(): bool
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return false;
        }

        return $user->bolehLihatSemua() || in_array($user->role, [Role::Gudang, Role::Logistik, Role::Supervisor]);
    }
}
