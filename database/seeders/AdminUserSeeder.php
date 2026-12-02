<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Pastikan ada satu akun admin panel.
 *
 * Jika user 'admin' sudah ada, password-nya TIDAK diubah (hanya role & status
 * aktif yang dipastikan benar). Pada instalasi baru, password diambil dari
 * env SMI_ADMIN_PASSWORD; bila kosong, dibuat acak dan ditampilkan sekali.
 */
class AdminUserSeeder extends Seeder
{
    public function run(): void
    {
        $admin = User::where('username', 'admin')->first();

        if ($admin instanceof User) {
            $admin->forceFill(['role' => Role::Admin, 'aktif' => true])->save();

            $this->command?->info('Akun admin sudah ada — role dipastikan admin, password tidak diubah.');

            return;
        }

        $password = env('SMI_ADMIN_PASSWORD');
        $acak = blank($password);

        if ($acak) {
            $password = Str::password(16);
        }

        User::create([
            'name' => 'Admin SMI',
            'username' => 'admin',
            'email' => 'admin@smi.local',
            'password' => $password,
            'role' => Role::Admin,
            'aktif' => true,
        ]);

        $this->command?->info('Akun admin dibuat: admin / '.$password);

        if ($acak) {
            $this->command?->warn('Password dibuat acak — simpan sekarang, tidak akan ditampilkan lagi.');
        }
    }
}
