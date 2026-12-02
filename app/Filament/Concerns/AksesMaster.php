<?php

namespace App\Filament\Concerns;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * Kontrol akses ke resource master data (Barang, Gudang, Customer, dll).
 *
 * Super Admin  → full CRUD
 * Finance (admin)    → baca semua, buat & edit
 * Supervisor         → baca semua, buat & edit stok buffer
 * Gudang             → baca milik gudangnya saja
 * Sales              → baca barang yang relevan dengan penjualan
 */
trait AksesMaster
{
    public static function canViewAny(): bool
    {
        return static::bolehAksesMaster();
    }

    public static function canCreate(): bool
    {
        return in_array(auth()->user()?->role ?? Role::Gudang, [Role::SuperAdmin, Role::Admin], true);
    }

    public static function canEdit(Model $record): bool
    {
        return in_array(auth()->user()?->role ?? Role::Gudang, [Role::SuperAdmin, Role::Admin], true);
    }

    public static function canDelete(Model $record): bool
    {
        return auth()->user()?->role === Role::SuperAdmin;
    }

    public static function canDeleteAny(): bool
    {
        return auth()->user()?->role === Role::SuperAdmin;
    }

    /**
     * Boleh MELIHAT master data? Finance dan Supervisor boleh lihat semua.
     * Gudang hanya milik gudangnya. Sales melihat barang yang relevan untuk penjualan.
     */
    protected static function bolehAksesMaster(): bool
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return false;
        }

        // Super Admin, Finance, Supervisor — lihat semua
        if (in_array($user->role, [Role::SuperAdmin, Role::Admin, Role::Supervisor], true)) {
            return true;
        }

        // Gudang — lihat unit milik gudangnya
        if ($user->role === Role::Gudang && $user->gudang_id !== null) {
            return true;
        }

        // Sales — lihat master barang (untuk proses penjualan)
        if ($user->role === Role::Marketing) {
            return true;
        }

        return false;
    }
}
