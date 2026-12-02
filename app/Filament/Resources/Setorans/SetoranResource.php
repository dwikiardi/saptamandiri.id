<?php

namespace App\Filament\Resources\Setorans;

use App\Enums\Role;
use App\Enums\StatusSetoran;
use App\Filament\Resources\Setorans\Pages\ListSetorans;
use App\Filament\Resources\Setorans\Pages\ViewSetoran;
use App\Filament\Resources\Setorans\Tables\SetoransTable;
use App\Models\Setoran;
use App\Models\User;
use BackedEnum;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;

/**
 * Riwayat setoran: satu baris satu transfer (TRX-xxxxx).
 *
 * Dokumen hanya lahir dari bulk action "Setoran — Sudah Transfer" di
 * Gudang Siap Edar PerArea; tidak ada lagi pembuatan manual/tagihan per
 * periode karena admin tidak pernah menagih sales.
 */
class SetoranResource extends Resource
{
    protected static ?string $model = Setoran::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static string|\UnitEnum|null $navigationGroup = 'Penjualan';

    protected static ?string $modelLabel = 'Riwayat Setoran';

    protected static ?string $pluralModelLabel = 'Riwayat Setoran';

    protected static ?string $navigationLabel = 'Riwayat Setoran';

    protected static ?int $navigationSort = 4;

    protected static ?string $slug = 'setoran';

    public static function table(Table $table): Table
    {
        return SetoransTable::configure($table);
    }

    public static function getRelations(): array
    {
        return [];
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->with(['marketing', 'pencatat'])
            ->untukPengguna();
    }

    public static function getPages(): array
    {
        return [
            'index' => ListSetorans::route('/'),
            'view' => ViewSetoran::route('/{record}'),
        ];
    }

    public static function canViewAny(): bool
    {
        return static::bolehAkses();
    }

    public static function canCreate(): bool
    {
        return false;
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

        return $user->bolehLihatSemua()
            || $user->role === Role::Admin
            || $user->role === Role::Supervisor
            || $user->role === Role::Marketing;
    }
}
