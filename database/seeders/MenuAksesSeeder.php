<?php

namespace Database\Seeders;

use App\Models\User;
use App\Support\MenuAkses;
use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Tanam role Spatie + permission `menu:<slug>` sesuai PERILAKU KODE saat ini.
 *
 * Sumber centang di bawah = matriks gate `canViewAny()`/`canAccess()` yang
 * diambil langsung dari produksi (18 menu × 6 peran). Jadi setelah seeder ini
 * jalan, sidebar tampil PERSIS seperti sebelum ada Spatie — tidak ada menu yang
 * hilang sendiri. Perubahan hanya terjadi kalau admin memilih di "Akses Menu".
 *
 * Idempotent: dijalankan ulang hanya menyamakan role→permission, tidak
 * menggandakan baris.
 */
class MenuAksesSeeder extends Seeder
{
    /** role => daftar slug menu yang boleh dilihat (super_admin selalu semua). */
    private const MATRIKS = [
        // Admin/Finance: seluruh pekerjaan.
        'admin' => [
            'barang', 'marketing', 'gudang', 'pt_rs', 'perantara', 'ekspedisi',
            'buffer_stock', 'pengambilan_buffer', 'gudang_siap_edar', 'pengiriman',
             'proses_admin',
            'pembayaran', 'laporan', 'pengaturan_tarif',
        ],
        // Supervisor gudang: stok, pengiriman, dan memeriksa setoran sales.
        'supervisor' => [
            'barang', 'gudang', 'pt_rs', 'ekspedisi',
            'buffer_stock', 'pengambilan_buffer', 'gudang_siap_edar',
            'pengiriman', 'pembayaran',
        ],
        // Gudang: dari barang masuk sampai ditandai terjual. Bukan urusan uang.
        'gudang' => [
            'barang', 'gudang', 'pt_rs', 'ekspedisi',
            'buffer_stock', 'pengambilan_buffer', 'gudang_siap_edar',
            'pengiriman',
        ],
        // Sales: barang & rumah sakit yang dijualnya, lalu alur uangnya sendiri.
        'marketing' => [
            'barang', 'pt_rs', 'ekspedisi',
            'gudang_siap_edar',  'proses_admin',
            'pembayaran', 'laporan_penjualan',
        ],
        // Logistik: hanya pengiriman.
        'logistik' => [
            'pengiriman',
        ],
    ];

    private const PERAN = ['super_admin', 'admin', 'supervisor', 'gudang', 'marketing', 'logistik'];

    /** Sinkron role Spatie ke setiap akun dari kolom `users.role`. */
    private function tautkanPengguna(): void
    {
        \App\Models\User::query()
            ->select('id', 'role')
            ->chunkById(200, function ($users): void {
                foreach ($users as $user) {
                    $nama = $user->role instanceof \App\Enums\Role
                        ? $user->role->value
                        : (string) $user->role;

                    if (in_array($nama, self::PERAN, true)) {
                        $user->assignRole($nama);
                    }
                }
            });
    }

    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        foreach (self::PERAN as $nama) {
            Role::firstOrCreate(['name' => $nama, 'guard_name' => 'web']);
        }

        foreach (array_keys(MenuAkses::MENUS) as $slug) {
            Permission::firstOrCreate([
                'name' => MenuAkses::permission($slug),
                'guard_name' => 'web',
            ]);
        }

        // Super Admin: seluruh menu supaya tidak mungkin terkunci sendiri —
        // kecuali yang memang digate kode ke peran lain (Laporan Penjualan =
        // khusus marketing), supaya setelan ini mencerminkan perilaku kode.
        $semuaKecualiMarketing = array_values(array_diff(
            MenuAkses::namaPermission(),
            [MenuAkses::permission('laporan_penjualan')],
        ));

        Role::findByName('super_admin', 'web')->syncPermissions($semuaKecualiMarketing);

        foreach (self::MATRIKS as $role => $slugs) {
            $roleModel = Role::findByName($role, 'web');
            $permissionLain = $roleModel->permissions
                ->reject(fn (Permission $permission): bool => str_starts_with($permission->name, MenuAkses::PREFIX))
                ->all();

            $roleModel->syncPermissions([
                ...$permissionLain,
                ...array_map(MenuAkses::permission(...), $slugs),
            ]);
        }

        // Bersihkan role→permission yang tidak ada lagi di peta menu.
        Permission::query()
            ->where('name', 'like', MenuAkses::PREFIX.'%')
            ->whereNotIn('name', MenuAkses::namaPermission())
            ->delete();

        $this->tautkanPengguna();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        MenuAkses::lupakanCache();

        $this->command?->info('Akses menu ditanam: '.count(MenuAkses::MENUS).' menu × '.count(self::PERAN).' peran.');
    }
}