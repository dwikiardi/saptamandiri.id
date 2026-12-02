<?php

namespace App\Filament\Concerns;

use App\Models\User;

/**
 * Batasi halaman Filament ke role tertentu.
 *
 * Dipakai halaman yang TIDAK boleh dibuka marketing selama akun mereka belum
 * diaktifkan klien — misalnya Laporan (menampilkan data semua gudang) dan
 * Pengaturan (tarif & persentase).
 *
 * Sebelum ini, halaman Laporan bisa dibuka SEMUA role yang bisa login, jadi
 * begitu akun marketing diaktifkan, marketing otomatis bisa membaca laporan
 * seluruh perusahaan. Pembatas ini menutup celah itu sebelum terbuka.
 */
trait AksesTerbatas
{
    /**
     * Role yang boleh membuka halaman ini. Default: admin & supervisor.
     *
     * @return array<int, \App\Enums\Role>
     */
    protected static function roleYangBoleh(): array
    {
        return [\App\Enums\Role::SuperAdmin, \App\Enums\Role::Admin];
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        if (! $user instanceof User) {
            return false;
        }

        return in_array($user->role, static::roleYangBoleh(), true);
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canAccess();
    }
}
