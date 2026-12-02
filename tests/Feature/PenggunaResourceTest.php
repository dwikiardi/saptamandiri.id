<?php

namespace Tests\Feature;

use App\Enums\Role;
use App\Enums\StatusUnit;
use App\Enums\ViaPenjualan;
use App\Filament\Resources\Units\Pages\EditUnit;
use App\Filament\Resources\Users\Pages\CreateUser;
use App\Models\Barang;
use App\Models\BarangVarian;
use App\Models\Gudang;
use App\Models\Marketing;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use PHPUnit\Framework\Attributes\DataProvider;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Regresi untuk dua bug yang membuat panel tidak bisa dipakai.
 *
 * BUG 1 — "tambah pengguna selalu gagal".
 *   Migrasi `2026_09_22_040000_add_username_to_users_table` membungkus
 *   `$table->string('email')->nullable()->change();` dengan guard
 *   `getDriverName() === 'mysql'`. Produksi memakai `DB_CONNECTION=mariadb`,
 *   yang di Laravel 11+ mengembalikan string `mariadb`, jadi guard selalu FALSE
 *   dan `users.email` tetap NOT NULL. Setiap simpan gagal dengan
 *   `SQLSTATE[23000] ... 1048 Column 'email' cannot be null`.
 *
 * BUG 2 — field kondisional selalu tersembunyi.
 *   Closure `->visible(fn (Get $get) => $get('role') === Role::Gudang->value)`
 *   membandingkan *objek enum* dengan *string*. Filament 5 memasang
 *   `EnumStateCast` pada Select yang memakai enum sebagai options, sehingga
 *   `$get('role')` mengembalikan `Role::Gudang`, bukan `'gudang'`.
 *   Akibatnya:
 *     - di form Pengguna, pemilih Gudang/Marketing tidak pernah muncul →
 *       admin tidak bisa menempatkan akun gudang;
 *     - di form & action Unit, blok Regular/RS/Donasi tidak pernah muncul →
 *       admin tidak bisa mengisi data penjualan sama sekali.
 *
 * Perbaikannya membandingkan enum dengan enum. Test di bawah mengunci keduanya.
 */
class PenggunaResourceTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->admin()->create();
    }

    private function varian(): BarangVarian
    {
        $barang = Barang::factory()->create();

        return BarangVarian::create([
            'barang_id' => $barang->id,
            'kode_varian' => 'UJI-'.fake()->unique()->numberBetween(1000, 9999),
            'nama_varian' => 'Varian Uji',
            'price_list' => 1_000_000,
            'harga_pokok' => 200_000,
        ]);
    }

    private function unit(ViaPenjualan $via): Unit
    {
        $varian = $this->varian();

        return Unit::create([
            'barang_id' => $varian->barang_id,
            'barang_varian_id' => $varian->id,
            'gudang_id' => Gudang::factory()->create()->id,
            'tanggal_masuk' => now(),
            'status' => StatusUnit::MenungguAdmin,
            'tgl_terjual' => now(),
            'via' => $via,
        ]);
    }

    /**
     * Peta nama field → terlihat/tidak, untuk seluruh form.
     *
     * @return array<string, bool>
     */
    private function petaVisible($schema): array
    {
        $peta = [];

        $walk = function ($s) use (&$walk, &$peta): void {
            foreach ($s->getComponents(withActions: false, withHidden: true) as $comp) {
                if (method_exists($comp, 'getName') && filled($comp->getName())) {
                    $peta[$comp->getName()] = $comp->isVisible();
                }

                foreach ($comp->getChildSchemas(withHidden: true) as $child) {
                    $walk($child);
                }
            }
        };

        $walk($schema);

        return $peta;
    }

    // ------------------------------------------------------------------
    // BUG 1 — skema & migrasi
    // ------------------------------------------------------------------

    public function test_skema_users_mengizinkan_email_kosong(): void
    {
        $kolom = collect(\Illuminate\Support\Facades\Schema::getColumns('users'))
            ->firstWhere('name', 'email');

        $this->assertNotNull($kolom, 'Kolom users.email tidak ditemukan.');
        $this->assertTrue(
            $kolom['nullable'],
            "users.email masih NOT NULL — simpan pengguna tanpa email akan gagal "
            ."dengan \"Column 'email' cannot be null\"."
        );

        $unique = collect(\Illuminate\Support\Facades\Schema::getIndexes('users'))
            ->contains(fn (array $i): bool => $i['unique'] && in_array('email', $i['columns'], true));

        $this->assertTrue($unique, 'Index UNIQUE pada users.email hilang.');
    }

    /**
     * Anti-kambuh: guard migrasi tidak boleh menyebut 'mysql' saja, karena
     * driver produksi bernama 'mariadb'.
     */
    public function test_tidak_ada_guard_migrasi_yang_menyebut_mysql_saja(): void
    {
        $pelanggar = [];

        foreach (glob(database_path('migrations/*.php')) as $berkas) {
            $isi = file_get_contents($berkas) ?: '';

            if (! str_contains($isi, 'getDriverName') || str_contains($isi, 'mariadb')) {
                continue;
            }

            foreach (explode("\n", $isi) as $no => $baris) {
                if (str_contains($baris, 'getDriverName') && str_contains($baris, 'mysql')) {
                    $pelanggar[] = basename($berkas).':'.($no + 1).' → '.trim($baris);
                }
            }
        }

        $this->assertSame([], $pelanggar, implode("\n", array_merge(
            ['Guard migrasi hanya menyebut `mysql`, padahal produksi `mariadb`.'],
            ["Pakai in_array(\$driver, ['mysql', 'mariadb']) atau hapus guard-nya:"],
            $pelanggar,
        )));
    }

    public function test_pengguna_tanpa_email_dapat_disimpan(): void
    {
        $user = User::factory()->create([
            'username' => 'gudang-bali',
            'email' => null,
            'role' => Role::Gudang,
        ]);

        $this->assertNull($user->fresh()->email);
        $this->assertDatabaseHas('users', ['username' => 'gudang-bali', 'email' => null]);
    }

    public function test_beberapa_pengguna_tanpa_email_tetap_boleh(): void
    {
        User::factory()->create(['username' => 'gudang-a', 'email' => null]);
        User::factory()->create(['username' => 'gudang-b', 'email' => null]);

        $this->assertSame(2, User::query()->whereNull('email')->count());
    }

    // ------------------------------------------------------------------
    // BUG 2 — field kondisional
    // ------------------------------------------------------------------

    public function test_pemilih_gudang_muncul_saat_role_gudang(): void
    {
        $page = Livewire::actingAs($this->admin())->test(CreateUser::class);

        $page->fillForm(['role' => Role::Gudang->value]);
        $peta = $this->petaVisible($page->instance()->form);

        $this->assertTrue($peta['gudang_id'] ?? false, 'Pemilih Gudang tidak muncul untuk role Gudang.');

        $page->fillForm(['role' => Role::Marketing->value]);
        $peta = $this->petaVisible($page->instance()->form);

        $this->assertFalse($peta['gudang_id'] ?? true, 'Pemilih Gudang tidak seharusnya muncul untuk role Marketing.');
    }

    /**
     * Dropdown "pilih marketing" sudah dihapus: akun marketing dibuatkan
     * otomatis dan baris masternya ditautkan dari Nama Lengkap. Kalau field
     * ini muncul lagi, nama punya dua tempat yang bisa saling menyimpang.
     */
    public function test_tidak_ada_dropdown_pilih_marketing(): void
    {
        $page = Livewire::actingAs($this->admin())->test(CreateUser::class);

        $page->fillForm(['role' => Role::Marketing->value]);
        $peta = $this->petaVisible($page->instance()->form);

        $this->assertArrayNotHasKey(
            'marketing_id',
            $peta,
            'Dropdown marketing_id muncul lagi — seharusnya tautan dibuat otomatis dari Nama Lengkap.'
        );
    }

    public function test_admin_dapat_menambah_akun_gudang_tanpa_email(): void
    {
        $gudang = Gudang::factory()->create(['nama' => 'Gudang Bali']);

        Livewire::actingAs($this->admin())
            ->test(CreateUser::class)
            ->fillForm([
                'name' => 'Operator Bali',
                'username' => 'operator-bali',
                'email' => null,
                'password' => 'rahasia123',
                'role' => Role::Gudang->value,
                'aktif' => true,
                'gudang_id' => $gudang->id,
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertDatabaseHas('users', [
            'username' => 'operator-bali',
            'email' => null,
            'role' => Role::Gudang->value,
            'gudang_id' => $gudang->id,
        ]);
    }

    public function test_akun_gudang_wajib_dipasangkan_gudang(): void
    {
        Livewire::actingAs($this->admin())
            ->test(CreateUser::class)
            ->fillForm([
                'name' => 'Operator Tanpa Gudang',
                'username' => 'operator-kosong',
                'password' => 'rahasia123',
                'role' => Role::Gudang->value,
                'aktif' => true,
                'gudang_id' => null,
            ])
            ->call('create')
            ->assertHasFormErrors(['gudang_id']);

        $this->assertDatabaseMissing('users', ['username' => 'operator-kosong']);
    }

    /**
     * @return array<string, array{0: ViaPenjualan, 1: array<int, string>}>
     */
    public static function jalur(): array
    {
        return [
            'regular' => [ViaPenjualan::Regular, ['nilai_ppn_11_reg', 'tim_leader_reg', 'total_ditransfer_reg']],
            'rs' => [ViaPenjualan::RS, ['customer_id', 'no_invoice', 'nilai_invoice', 'nilai_ppn_11_rs', 'total_ditransfer_rs']],
            'donasi' => [ViaPenjualan::Donasi, ['ke_dokter_siapa', 'harga_yang_dibayar']],
        ];
    }

    /**
     * @param  array<int, string>  $harusTampil
     */
    #[DataProvider('jalur')]
    public function test_blok_penjualan_muncul_sesuai_jalur(ViaPenjualan $via, array $harusTampil): void
    {
        $unit = $this->unit($via);

        $peta = $this->petaVisible(
            Livewire::actingAs($this->admin())
                ->test(EditUnit::class, ['record' => $unit->getKey()])
                ->instance()->form
        );

        foreach ($harusTampil as $field) {
            $this->assertTrue(
                $peta[$field] ?? false,
                "Field '{$field}' tidak muncul untuk jalur {$via->value} — admin tidak bisa mengisi data penjualan."
            );
        }

        // Field milik jalur lain tidak boleh ikut muncul.
        $semua = array_merge(...array_map(fn (array $j): array => $j[1], array_values(self::jalur())));
        foreach (array_diff($semua, $harusTampil) as $field) {
            $this->assertFalse(
                $peta[$field] ?? true,
                "Field '{$field}' muncul padahal jalurnya bukan {$via->value}."
            );
        }
    }

    /**
     * Bukti ujung: admin benar-benar bisa menyelesaikan unit lewat action,
     * bukan sekadar field-nya terlihat.
     */
    public function test_admin_dapat_menyelesaikan_unit_lewat_action(): void
    {
        $unit = $this->unit(ViaPenjualan::Regular);

        Livewire::actingAs($this->admin())
            ->test(\App\Filament\Resources\Units\Pages\ListUnits::class)
            ->callAction(
                \Filament\Actions\Testing\TestAction::make('lengkapiPenjualan')->table($unit),
                ['via' => ViaPenjualan::Regular->value],
            )
            ->assertHasNoActionErrors();

        $this->assertSame(StatusUnit::Completed, $unit->refresh()->status);
    }

    public function test_login_pengguna_baru_memakai_username(): void
    {
        User::factory()->create([
            'username' => 'operator-bali',
            'email' => null,
            'password' => Hash::make('rahasia123'),
            'role' => Role::Admin,
        ]);

        $this->assertTrue(\Illuminate\Support\Facades\Auth::attempt([
            'username' => 'operator-bali',
            'password' => 'rahasia123',
        ]));
    }

    // ------------------------------------------------------------------
    // Tautan akun marketing ↔ master marketings
    // ------------------------------------------------------------------

    /**
     * Tanpa tautan, `Unit::untukPengguna()` membaca marketing_id === null lalu
     * mengembalikan `whereRaw('1 = 0')` — akunnya bisa login tapi melihat NOL
     * unit. Jadi tautan ini syarat akunnya berguna, bukan kenyamanan.
     */
    public function test_akun_marketing_otomatis_tertaut_ke_master(): void
    {
        $master = Marketing::create(['nama' => 'arman', 'tim' => 'Barat', 'aktif' => true]);

        $user = User::create([
            'name' => 'arman',
            'username' => 'arman',
            'email' => null,
            'password' => 'rahasia123',
            'role' => Role::Marketing,
            'aktif' => true,
        ]);

        $this->assertSame($master->id, $user->fresh()->marketing_id);
        $this->assertSame(1, Marketing::query()->where('nama', 'arman')->count(), 'Master tidak boleh terduplikasi.');
    }

    public function test_akun_marketing_baru_membuatkan_master_bila_belum_ada(): void
    {
        $user = User::create([
            'name' => 'Ujang Saepul',
            'username' => 'ujang.saepul',
            'email' => null,
            'password' => 'rahasia123',
            'role' => Role::Marketing,
            'aktif' => true,
        ]);

        $master = Marketing::query()->find($user->fresh()->marketing_id);

        $this->assertNotNull($master, 'Baris master tidak dibuatkan untuk akun marketing baru.');
        $this->assertSame('Ujang Saepul', $master->nama);
    }

    /**
     * Data master hasil impor Excel memakai huruf kecil; nama akun biasanya
     * huruf besar di awal. Pencocokan harus tetap menemukan baris yang sama.
     */
    public function test_pencocokan_master_tidak_peka_huruf_besar_kecil(): void
    {
        $master = Marketing::create(['nama' => 'wisnu', 'tim' => 'Barat', 'aktif' => true]);

        $user = User::create([
            'name' => 'Wisnu',
            'username' => 'wisnu',
            'email' => null,
            'password' => 'rahasia123',
            'role' => Role::Marketing,
            'aktif' => true,
        ]);

        $this->assertSame($master->id, $user->fresh()->marketing_id);
        $this->assertSame(1, Marketing::count(), 'Baris master baru tidak seharusnya dibuat.');
    }

    /**
     * Satu baris master tidak boleh dipakai dua akun — dua akun yang menunjuk
     * marketing sama akan melihat data identik dan selisih angka sulit dilacak.
     */
    public function test_ganti_role_melepaskan_tautan_marketing(): void
    {
        $master = Marketing::create(['nama' => 'deni', 'tim' => 'Barat', 'aktif' => true]);

        $user = User::create([
            'name' => 'deni',
            'username' => 'deni',
            'email' => null,
            'password' => 'rahasia123',
            'role' => Role::Marketing,
            'aktif' => true,
        ]);

        $this->assertSame($master->id, $user->fresh()->marketing_id);

        $user->forceFill(['role' => Role::Gudang, 'gudang_id' => Gudang::factory()->create()->id])->save();

        $this->assertNull($user->fresh()->marketing_id, 'Tautan harus dilepas saat role berubah.');
        $this->assertSame(1, Marketing::count(), 'Baris master tidak boleh ikut terhapus.');
    }

    public function test_seeder_membuatkan_akun_untuk_setiap_marketing(): void
    {
        Marketing::create(['nama' => 'acong', 'tim' => 'Barat', 'aktif' => true]);
        Marketing::create(['nama' => 'angga', 'tim' => 'Timur', 'aktif' => true]);

        $this->seed(\Database\Seeders\MarketingUserSeeder::class);

        $this->assertSame(2, User::query()->where('role', Role::Marketing)->count());

        foreach (Marketing::all() as $master) {
            $this->assertTrue(
                User::query()->where('marketing_id', $master->id)->exists(),
                "Marketing {$master->nama} tidak punya akun."
            );
        }
    }

    public function test_seeder_tidak_menimpa_password_akun_yang_sudah_ada(): void
    {
        Marketing::create(['nama' => 'fuad', 'tim' => 'Barat', 'aktif' => true]);

        $this->seed(\Database\Seeders\MarketingUserSeeder::class);

        $user = User::query()->where('role', Role::Marketing)->firstOrFail();
        $hashSebelum = $user->password;

        $this->seed(\Database\Seeders\MarketingUserSeeder::class);

        $this->assertSame($hashSebelum, $user->fresh()->password, 'Password akun lama tidak boleh diubah seeder.');
        $this->assertSame(1, User::query()->where('role', Role::Marketing)->count(), 'Seeder tidak idempotent.');
    }

    public function test_akun_marketing_hanya_melihat_unit_miliknya(): void
    {
        $master = Marketing::create(['nama' => 'taryam', 'tim' => 'Tengah', 'aktif' => true]);
        $lain = Marketing::create(['nama' => 'rizky', 'tim' => 'Barat', 'aktif' => true]);

        $user = User::create([
            'name' => 'taryam', 'username' => 'taryam', 'email' => null,
            'password' => 'rahasia123', 'role' => Role::Marketing, 'aktif' => true,
        ]);

        $milikSendiri = $this->unit(ViaPenjualan::Regular);
        $milikSendiri->forceFill(['marketing_id' => $master->id])->save();

        $milikOrangLain = $this->unit(ViaPenjualan::Regular);
        $milikOrangLain->forceFill(['marketing_id' => $lain->id])->save();

        $terlihat = Unit::query()->untukPengguna($user)->pluck('id');

        $this->assertTrue($terlihat->contains($milikSendiri->id), 'Unit miliknya sendiri harus terlihat.');
        $this->assertFalse($terlihat->contains($milikOrangLain->id), 'Unit marketing lain tidak boleh terlihat.');
    }
}
