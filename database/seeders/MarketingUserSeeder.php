<?php

namespace Database\Seeders;

use App\Enums\Role;
use App\Models\Marketing;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

/**
 * Buatkan satu akun login untuk setiap marketing di master `marketings`.
 *
 * Kenapa begini: marketing sudah punya baris di tabel `marketings` (nama, tim,
 * area) dan baris itu sudah ditunjuk oleh `units.marketing_id` serta
 * `targets.marketing_id`. Yang belum ada hanyalah akun loginnya. Seeder ini
 * hanya menambahkan akun dan MENAUTKANNYA ke baris master yang sudah ada —
 * tidak membuat master baru, tidak menyentuh unit mana pun.
 *
 * Idempotent: pencocokan memakai `marketing_id`, lalu jatuh ke `username`.
 * Password akun yang sudah ada TIDAK pernah ditimpa.
 *
 * Password:
 *   - ambil dari env SMI_MARKETING_PASSWORD bila diisi (satu password untuk
 *     semua, praktis saat distribusi awal);
 *   - kalau kosong, dibuat acak per akun dan ditampilkan SEKALI di akhir.
 *
 * PENTING: akun marketing belum bisa login selama
 * `SMI_MARKETING_AKSES_PANEL=false`. Seeder ini memberi peringatan bila
 * masih false, tapi tidak mengubahnya sendiri.
 */
class MarketingUserSeeder extends Seeder
{
    public function run(): void
    {
        $marketings = Marketing::query()->orderBy('nama')->get();

        if ($marketings->isEmpty()) {
            $this->command?->warn('Master marketing kosong — jalankan MasterDataSeeder dulu.');

            return;
        }

        $passwordTetap = env('SMI_MARKETING_PASSWORD');
        $dibuat = [];
        $dilewati = [];
        $dibuatAcak = false;

        foreach ($marketings as $marketing) {
            $sudahAda = User::query()
                ->where('marketing_id', $marketing->id)
                ->orWhere('username', $this->username($marketing->nama))
                ->first();

            if ($sudahAda instanceof User) {
                // Pastikan perannya benar & tautannya utuh, tanpa menyentuh
                // password atau nama yang mungkin sudah diubah admin.
                $perluSimpan = $sudahAda->role !== Role::Marketing
                    || $sudahAda->marketing_id !== $marketing->id;

                if ($perluSimpan) {
                    $sudahAda->forceFill([
                        'role' => Role::Marketing,
                        'marketing_id' => $marketing->id,
                    ])->save();
                }

                $dilewati[] = $sudahAda->username;

                continue;
            }

            $acak = blank($passwordTetap);
            $password = $acak ? Str::password(12) : $passwordTetap;
            $dibuatAcak = $dibuatAcak || $acak;

            User::create([
                // Nama akun mengikuti nama master apa adanya. Kalau diubah
                // jadi Title Case, tampilan akun dan master berbeda dan
                // admin mengira keduanya orang berlainan.
                'name' => $marketing->nama,
                'username' => $this->username($marketing->nama),
                'email' => null,
                'password' => $password,
                'role' => Role::Marketing,
                'marketing_id' => $marketing->id,
                'gudang_id' => null,
                'aktif' => (bool) $marketing->aktif,
            ]);

            $dibuat[] = [$this->username($marketing->nama), $password, $marketing->nama];
        }

        $this->lapor($dibuat, $dilewati, $dibuatAcak);
    }

    /**
     * Username dari nama marketing: huruf kecil, tanpa spasi.
     * `acong` → `acong`, `Ujang Saepul` → `ujang.saepul`.
     */
    private function username(string $nama): string
    {
        return Str::slug(trim($nama), '.') ?: Str::lower(trim($nama));
    }

    /**
     * @param  array<int, array{0: string, 1: string, 2: string}>  $dibuat
     * @param  array<int, string>  $dilewati
     */
    private function lapor(array $dibuat, array $dilewati, bool $dibuatAcak): void
    {
        if ($dibuat === [] && $dilewati === []) {
            return;
        }

        if ($dilewati !== []) {
            $this->command?->info(sprintf(
                '%d akun marketing sudah ada — password tidak diubah: %s',
                count($dilewati),
                implode(', ', $dilewati),
            ));
        }

        if ($dibuat !== []) {
            $this->command?->info(sprintf('%d akun marketing dibuat:', count($dibuat)));

            foreach ($dibuat as [$username, $password, $nama]) {
                $this->command?->line(sprintf('  %-16s %-16s (%s)', $username, $password, $nama));
            }

            if ($dibuatAcak) {
                $this->command?->warn('Password dibuat acak — simpan sekarang, tidak akan ditampilkan lagi.');
                $this->command?->warn('Ganti lewat menu Pengguna setelah pemiliknya login pertama kali.');
            }
        }

        if (! config('smi.marketing.akses_panel')) {
            $this->command?->warn(
                'SMI_MARKETING_AKSES_PANEL masih false — akun marketing BELUM bisa login. '
                .'Set ke true di .env lalu jalankan: php artisan config:clear'
            );
        }
    }
}
