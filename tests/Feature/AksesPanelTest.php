<?php

namespace Tests\Feature;

use App\Filament\Auth\Login;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Plan §F1 — login, role & policy.
 */
class AksesPanelTest extends TestCase
{
    use RefreshDatabase;

    public function test_tamu_diarahkan_ke_halaman_login(): void
    {
        $this->get('/app')->assertRedirect('/app/login');
    }

    public function test_login_memakai_username_bukan_email(): void
    {
        $this->get('/app/login')->assertSuccessful()->assertSee('Username');
    }

    public function test_admin_dapat_masuk_panel(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->get('/app')->assertSuccessful();
    }

    public function test_pengguna_nonaktif_ditolak_panel(): void
    {
        $user = User::factory()->marketing()->nonaktif()->create();

        $this->actingAs($user)->get('/app')->assertForbidden();
    }

    public function test_admin_dapat_melihat_menu_master(): void
    {
        $admin = User::factory()->admin()->create();

        foreach (['/app/barangs', '/app/marketings', '/app/gudangs', '/app/customers', '/app/perantaras', '/app/users', '/app/pengaturan'] as $url) {
            $this->actingAs($admin)->get($url)->assertSuccessful();
        }
    }

    public function test_supervisor_dapat_melihat_menu_master_tetapi_tidak_dapat_mengelola_pengguna(): void
    {
        $supervisor = User::factory()->supervisor()->create();

        $this->actingAs($supervisor)->get('/app/barangs')->assertSuccessful();
        $this->actingAs($supervisor)->get('/app/users')->assertForbidden();
        $this->actingAs($supervisor)->get('/app/pengaturan')->assertForbidden();
    }

    public function test_role_gudang_tidak_dapat_membuka_menu_master(): void
    {
        $gudang = User::factory()->gudang()->create();

        $this->actingAs($gudang)->get('/app')->assertSuccessful();

        foreach (['/app/barangs', '/app/marketings', '/app/gudangs', '/app/customers', '/app/perantaras', '/app/users', '/app/pengaturan'] as $url) {
            $this->actingAs($gudang)->get($url)->assertForbidden();
        }
    }

    /**
     * PLAN §7b: tahap awal dijalankan TANPA akun marketing.
     *
     * Dulu test ini menuntut marketing bisa masuk panel (lalu ditolak di menu
     * master). Sekarang marketing ditolak sejak pintu masuk, karena aksesnya
     * menunggu konfirmasi klien lewat `smi.marketing.akses_panel`.
     *
     * Yang tetap dijaga: marketing tidak punya jalan apa pun ke data
     * perusahaan — bukan hanya menu master.
     */
    public function test_role_marketing_tidak_dapat_masuk_panel(): void
    {
        $marketing = User::factory()->marketing()->create();

        $this->actingAs($marketing)->get('/app')->assertForbidden();
        $this->actingAs($marketing)->get('/app/barangs')->assertForbidden();
    }

    public function test_marketing_dapat_masuk_setelah_akses_diaktifkan(): void
    {
        config(['smi.marketing.akses_panel' => true]);
        $marketing = User::factory()->marketing()->create();

        // Begitu klien mengonfirmasi, cukup satu setelan — tidak ada
        // perubahan kode lagi.
        $this->actingAs($marketing)->get('/app')->assertSuccessful();
        // Menu master tetap tertutup untuk mereka.
        $this->actingAs($marketing)->get('/app/barangs')->assertForbidden();
    }

    /**
     * Regresi 2026-09-25 — gagal login TIDAK memunculkan pesan apa pun.
     *
     * Sebab: Filament bawaan melempar ValidationException ke key `data.email`
     * (lihat vendor/filament/filament/src/Auth/Pages/Login.php::throwFailureValidationException).
     * Panel ini memakai field `username`, jadi `data.email` tidak pernah punya
     * komponen — pesannya dibuang diam-diam dan layar cuma diam.
     *
     * Akibatnya berbahaya untuk operator: salah ketik sandi terlihat sama
     * persis dengan aplikasi rusak.
     */
    public function test_login_gagal_menampilkan_pesan_kesalahan(): void
    {
        $user = User::factory()->gudang()->create();

        Livewire::test(Login::class)
            ->fillForm([
                "username" => $user->username,
                "password" => "sandi-yang-salah",
            ])
            ->call("authenticate")
            ->assertHasFormErrors(["username"]);

        $this->assertGuest();
    }

    /**
     * Lawan dari tes di atas: kredensial benar harus lolos, dan pesan gagal
     * tidak boleh muncul.
     */
    public function test_login_berhasil_tanpa_pesan_kesalahan(): void
    {
        $user = User::factory()->gudang()->create();

        Livewire::test(Login::class)
            ->fillForm([
                "username" => $user->username,
                "password" => "password",
            ])
            ->call("authenticate")
            ->assertHasNoFormErrors();

        $this->assertAuthenticatedAs($user);
    }

    /**
     * Username tidak dikenal harus menampilkan pesan yang sama seperti sandi
     * salah — jangan bocorkan akun mana yang ada (anti user-enumeration).
     */
    public function test_login_username_tidak_dikenal_menampilkan_pesan_sama(): void
    {
        Livewire::test(Login::class)
            ->fillForm([
                "username" => "tidak-ada-orang-ini",
                "password" => "apa-saja",
            ])
            ->call("authenticate")
            ->assertHasFormErrors(["username"]);

        $this->assertGuest();
    }

    /**
     * Regresi 2026-09-26 — akun NONAKTIF menampilkan pesan yang sama persis
     * dengan sandi salah, sehingga admin mengira sandinya keliru dan terus
     * mencoba.
     *
     * Sebabnya: Filament memanggil `throwFailureValidationException()` di DUA
     * tempat (vendor/.../Login.php baris 84 dan 103) — kredensial salah, dan
     * akun yang tidak boleh masuk. Keduanya memakai pesan yang sama.
     *
     * Saat ini kredensial sudah terbukti benar, jadi menyebut sebabnya aman:
     * tidak ada enumerasi akun yang mungkin.
     *
     * CATATAN: assert-nya memeriksa ISI pesan, bukan sekadar "ada error".
     * Versi pertama tes ini hanya memakai assertHasFormErrors(["username"]),
     * dan itu HIJAU bahkan dengan Login lama — hijau kosong, karena Login lama
     * memang sudah menampilkan error (hanya pesannya yang salah). Pesan yang
     * diperiksa itulah yang membedakan.
     */
    public function test_akun_nonaktif_menampilkan_pesan_khusus(): void
    {
        $user = User::factory()->gudang()->nonaktif()->create();

        $komponen = Livewire::test(Login::class)
            ->fillForm([
                "username" => $user->username,
                "password" => "password",
            ])
            ->call("authenticate")
            ->assertHasFormErrors(["username"]);

        $pesan = $komponen->errors()->get("data.username");

        $this->assertSame([__("login.nonaktif")], $pesan);
        $this->assertNotSame([__("auth.failed")], $pesan);

        $this->assertGuest();
    }

    /**
     * Marketing dengan `smi.marketing.akses_panel` mati: kredensialnya BENAR,
     * tapi pintunya tertutup. Operator harus diberi tahu bahwa akunnya belum
     * punya akses — bukan "sandi salah".
     */
    public function test_marketing_tanpa_akses_menampilkan_pesan_khusus(): void
    {
        config(["smi.marketing.akses_panel" => false]);
        $marketing = User::factory()->marketing()->create();

        $komponen = Livewire::test(Login::class)
            ->fillForm([
                "username" => $marketing->username,
                "password" => "password",
            ])
            ->call("authenticate")
            ->assertHasFormErrors(["username"]);

        $pesan = $komponen->errors()->get("data.username");

        $this->assertSame([__("login.tanpa_akses")], $pesan);
        $this->assertNotSame([__("auth.failed")], $pesan);

        $this->assertGuest();
    }

    /**
     * Pesan gagal dipasang di `username` DAN `password`.
     *
     * Dulu hanya di `username`, dan itu menyesatkan: operator membaca error di
     * bawah kolom Username lalu menyimpulkan username-nya salah, padahal
     * sandinya bisa jadi biang keladinya.
     */
    public function test_pesan_gagal_menempel_di_username_dan_password(): void
    {
        $user = User::factory()->gudang()->create();

        Livewire::test(Login::class)
            ->fillForm([
                "username" => $user->username,
                "password" => "sandi-yang-salah",
            ])
            ->call("authenticate")
            ->assertHasFormErrors(["username", "password"]);

        $this->assertGuest();
    }

    /**
     * Pesan kredensial tidak boleh berbunyi seolah akunnya tidak ada.
     *
     * Bawaan Filament: "Kredensial yang diberikan tidak dapat ditemukan."
     * Operator membacanya sebagai "akun saya hilang", bukan "sandi saya
     * salah". `lang/id/auth.php` sudah punya kalimat yang menyebut kedua
     * kemungkinan; tes ini menjaga kalimat itu yang dipakai.
     */
    public function test_pesan_kredensial_menyebut_username_dan_sandi(): void
    {
        $user = User::factory()->gudang()->create();

        $pesan = __("auth.failed");

        $this->assertStringContainsString("kata sandi", $pesan);
        $this->assertStringNotContainsString("tidak dapat ditemukan", $pesan);

        Livewire::test(Login::class)
            ->fillForm([
                "username" => $user->username,
                "password" => "sandi-yang-salah",
            ])
            ->call("authenticate")
            ->assertHasFormErrors(["username"]);
    }

    /**
     * Sebab gagal TIDAK boleh terbawa dari percobaan sebelumnya.
     *
     * Komponen Livewire hidup terus selama halaman terbuka. Percobaan pertama
     * dengan akun nonaktif menyetel sebab `nonaktif`; tanpa reset di
     * getCredentialsFromFormData(), percobaan kedua dengan username
     * salah-ketik ikut menampilkan "Akun Anda tidak aktif" — pesan yang tidak
     * benar.
     */
    public function test_sebab_gagal_tidak_terbawa_ke_percobaan_berikutnya(): void
    {
        $nonaktif = User::factory()->gudang()->nonaktif()->create();

        $komponen = Livewire::test(Login::class)
            ->fillForm([
                "username" => $nonaktif->username,
                "password" => "password",
            ])
            ->call("authenticate")
            ->assertHasFormErrors(["username"]);

        $this->assertSame([__("login.nonaktif")], $komponen->errors()->get("data.username"));

        // Percobaan kedua di komponen yang SAMA, username tidak dikenal.
        // Pesannya WAJIB kembali ke pesan kredensial.
        $komponen
            ->fillForm([
                "username" => "tidak-ada-orang-ini",
                "password" => "apa-saja",
            ])
            ->call("authenticate")
            ->assertHasFormErrors(["username"]);

        $this->assertSame([__("auth.failed")], $komponen->errors()->get("data.username"));
        $this->assertNotSame([__("login.nonaktif")], $komponen->errors()->get("data.username"));

        $this->assertGuest();
    }
}
