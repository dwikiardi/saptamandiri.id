<?php

namespace App\Support;

use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Spatie\Permission\Models\Permission;

/**
 * Peta menu sidebar → permission Spatie `menu:<slug>`.
 *
 * Dipakai di TIGA tempat supaya tidak ada daftar ganda:
 *  - `NavigationItem::configureUsing()` menyembunyikan item yang tidak diizinkan;
 *  - halaman "Akses Menu" menampilkan centang per peran;
 *  - seeder menanam permission awal sesuai perilaku kode saat ini.
 *
 * Kunci peta = label sidebar apa adanya (label itulah yang dipakai
 * NavigationItem, bukan nama kelas resource).
 */
final class MenuAkses
{
    public const PREFIX = 'menu:';

    /** slug => label sidebar */
    public const MENUS = [
        'barang' => 'Barang & Varian',
        'marketing' => 'Daftar Sales',
        'gudang' => 'Lokasi Gudang',
        'pt_rs' => 'Rumah Sakit / Pembeli',
        'perantara' => 'Perantara',
        'ekspedisi' => 'Ekspedisi',
        'target_penjualan' => 'Target Penjualan',
        'buffer_stock' => 'Gudang Buffer Stock',
        'pengambilan_buffer' => 'Pengambilan Stok Buffer',
        'gudang_siap_edar' => 'Gudang Siap Edar',
        'proses_admin' => 'Data Terjual & Proses Admin',
        'pembayaran' => 'Riwayat Setoran',
        'pengiriman' => 'Pengiriman',
        'laporan_penjualan' => 'Laporan Penjualan',
        'laporan' => 'Laporan',
        'pengaturan_tarif' => 'Pengaturan Tarif',
        'pengguna' => 'Pengguna',
        'akses_menu' => 'Akses Menu',
    ];

    public static function permission(string $slug): string
    {
        return self::PREFIX.$slug;
    }

    public static function slugUntuk(string $label): ?string
    {
        $slug = array_search($label, self::MENUS, true);

        return $slug === false ? null : $slug;
    }

    /**
     * Boleh tampilkan menu ini?
     *
     * Fail-open pada dua keadaan, supaya konfigurasi yang belum lengkap tidak
     * mengunci orang di luar panel:
     *  - label bukan menu terdaftar (mis. "Profil") → jangan sentuh;
     *  - permission menu belum ditanam di database → anggap boleh.
     */
    public static function boleh(?User $user, string $label): bool
    {
        $slug = self::slugUntuk($label);

        if ($slug === null || ! $user instanceof User || ! $user->exists) {
            return true;
        }

        if (! self::terpasang()) {
            return true;
        }

        return $user->can(self::permission($slug));
    }

    /** Apakah seluruh permission menu sudah ada di database? */
    public static function terpasang(): bool
    {
        return Cache::rememberForever(
            'smi.menu-akses-terpasang',
            fn (): bool => Permission::query()
                ->where('guard_name', 'web')
                ->whereIn('name', self::namaPermission())
                ->count() >= count(self::MENUS),
        );
    }

    /** @return array<int, string> */
    public static function namaPermission(): array
    {
        return array_map(self::permission(...), array_keys(self::MENUS));
    }

    public static function lupakanCache(): void
    {
        Cache::forget('smi.menu-akses-terpasang');
    }
}