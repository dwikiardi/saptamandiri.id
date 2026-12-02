<?php

namespace App\Filament\Auth;

use App\Models\User;
use Filament\Auth\Pages\Login as BaseLogin;
use Filament\Facades\Filament;
use Filament\Forms\Components\TextInput;
use Filament\Models\Contracts\FilamentUser;
use Filament\Schemas\Components\Component;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Validation\ValidationException;
use SensitiveParameter;

/**
 * Login panel memakai `username` sebagai kredensial, bukan `email`.
 *
 * Dipakai lewat AdminPanelProvider: ->login(Login::class)
 */
class Login extends BaseLogin
{
    /**
     * Sebab gagal yang BOLEH ditampilkan, diisi oleh isUserAllowedToAccessPanel().
     *
     * Hanya berisi sebab NON-kredensial (akun nonaktif / belum punya akses).
     * Kegagalan kredensial sengaja tidak dibedakan — lihat
     * throwFailureValidationException().
     */
    protected ?string $sebabTidakBolehMasuk = null;

    /**
     * Ganti field `email` bawaan Filament dengan field `username`.
     */
    protected function getEmailFormComponent(): Component
    {
        return TextInput::make('username')
            ->label('Username')
            ->required()
            ->autocomplete('username')
            ->autofocus();
    }

    /**
     * Kredensial yang dikirim ke guard. EloquentUserProvider memakai isi array ini
     * sebagai klausa WHERE, jadi `username` akan dicocokkan ke kolom `users.username`.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    protected function getCredentialsFromFormData(#[SensitiveParameter] array $data): array
    {
        // Titik reset sebab gagal. Filament memanggil method ini SEKALI per
        // percobaan login, dan selalu SEBELUM kedua jalur gagal di bawah —
        // jadi tidak ada sebab basi yang terbawa dari percobaan sebelumnya.
        //
        // Tanpa reset ini: percobaan pertama dengan akun nonaktif menyetel
        // sebab `nonaktif`, lalu percobaan kedua dengan username salah-ketik
        // ikut menampilkan "akun tidak aktif" — pesan yang membingungkan dan
        // tidak benar. Komponen Livewire hidup terus selama halaman terbuka.
        $this->sebabTidakBolehMasuk = null;

        return [
            'username' => $data['username'],
            'password' => $data['password'],
        ];
    }

    /**
     * Apakah akun ini boleh masuk panel. Dipanggil Filament di DUA tempat:
     * sebelum tantangan multi-faktor, dan sekali lagi di dalam `attemptWhen`.
     *
     * Saat method ini dipanggil, kredensial SUDAH terbukti benar. Karena itu
     * aman menyebut sebabnya secara spesifik — tidak ada informasi soal akun
     * mana saja yang ada yang terbocor, sebab penyerang harus sudah tahu
     * username DAN sandi yang benar lebih dulu.
     *
     * Ini menutup kebingungan nyata di lapangan: akun nonaktif atau akun
     * marketing yang aksesnya belum dibuka sebelumnya menampilkan pesan yang
     * sama persis dengan sandi salah, sehingga admin mengira sandinya keliru
     * dan terus mencoba.
     */
    protected function isUserAllowedToAccessPanel(Authenticatable $user): bool
    {
        if (! ($user instanceof FilamentUser)) {
            return true;
        }

        if ($user->canAccessPanel(Filament::getCurrentOrDefaultPanel())) {
            return true;
        }

        $this->sebabTidakBolehMasuk = ($user instanceof User && ! $user->aktif)
            ? 'nonaktif'
            : 'tanpa_akses';

        return false;
    }

    /**
     * Gagal login harus KELIHATAN oleh operator, dengan pesan yang tidak
     * menyesatkan.
     *
     * Filament bawaan melempar error ke key `data.email` — hardcoded di
     * vendor/filament/filament/src/Auth/Pages/Login.php. Panel ini memakai
     * field `username`, jadi key `data.email` tidak punya komponen tujuan:
     * pesannya dibuang diam-diam dan halaman cuma diam. Operator tidak bisa
     * membedakan salah ketik sandi dari aplikasi rusak.
     *
     * Pesan dipasang di `username` DAN `password`, bukan hanya salah satu.
     * Dulu hanya di `username`, dan itu menyesatkan: operator membaca error
     * di bawah kolom Username lalu menyimpulkan username-nya yang salah,
     * padahal sandinya bisa jadi biang keladinya.
     *
     * Untuk kegagalan kredensial, pesannya WAJIB sama antara "username tidak
     * dikenal" dan "sandi salah" — kalau dibedakan, panel jadi alat untuk
     * menebak akun mana yang ada. Dijaga oleh
     * test_login_username_tidak_dikenal_menampilkan_pesan_sama.
     */
    protected function throwFailureValidationException(): never
    {
        $pesan = match ($this->sebabTidakBolehMasuk) {
            'nonaktif' => __('login.nonaktif'),
            'tanpa_akses' => __('login.tanpa_akses'),
            // Sebab kredensial: sengaja generik, lihat docblock di atas.
            // `auth.failed` sudah ada di lang/id/auth.php dan menyebut KEDUA
            // kemungkinan ("Nama pengguna atau kata sandi tidak sesuai."),
            // jauh lebih jelas daripada bawaan Filament yang berbunyi
            // "Kredensial yang diberikan tidak dapat ditemukan." — kalimat
            // yang terdengar seperti akunnya hilang.
            default => __('auth.failed'),
        };

        throw ValidationException::withMessages([
            'data.username' => $pesan,
            'data.password' => $pesan,
        ]);
    }
}
