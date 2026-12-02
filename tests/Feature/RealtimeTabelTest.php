<?php

namespace Tests\Feature;

use App\Enums\StatusUnit;
use App\Enums\ViaPenjualan;
use App\Events\UnitBerubah;
use App\Filament\Resources\Penjualans\Pages\ListPenjualans;
use App\Filament\Resources\Units\Pages\ListUnits;
use App\Models\Barang;
use App\Models\BarangVarian;
use App\Models\Gudang;
use App\Models\Marketing;
use App\Models\Unit;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\Event;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Tabel Aset & Menunggu Proses Admin menyegar lewat WebSocket, bukan hanya poll.
 *
 * Yang dikunci di sini bukan "ada listener" saja, tapi tiga hal yang paling
 * mudah rusak tanpa terlihat:
 *
 * 1. NAMA EVENT memakai titik di depan. Tanpa itu Echo menempelkan namespace
 *    `App\Events\` dan listener-nya tidak pernah cocok — tabel diam, tanpa error.
 * 2. KANALNYA PRIVAT. Kanal publik akan membocorkan keberadaan unit ke siapa pun
 *    yang tahu app key-nya.
 * 3. PAYLOAD-NYA KOSONG. Kanal `smi.unit` dipakai bersama semua role; begitu
 *    payload-nya berisi kode/nama/angka unit, batas `untukPengguna()` jebol lewat
 *    WebSocket karena penerima tinggal membaca payload tanpa query tersaring.
 *
 * Nomor 3 yang paling penting dan paling tidak kelihatan: semuanya tetap
 * "berhasil" dan tabel tetap bergerak — hanya datanya milik orang lain.
 */
class RealtimeTabelTest extends TestCase
{
    use RefreshDatabase;

    private const LISTENER = 'echo-private:smi.unit,.UnitBerubah';

    private function varian(): BarangVarian
    {
        $barang = Barang::factory()->create();

        return BarangVarian::create([
            'barang_id' => $barang->id,
            'kode_varian' => 'RT'.fake()->unique()->numberBetween(1000, 9999),
            'nama_varian' => 'Varian Realtime',
            'price_list' => 1_000_000,
            'harga_pokok' => 200_000,
        ]);
    }

    private function unit(array $atribut = []): Unit
    {
        $varian = $this->varian();

        return Unit::create(array_merge([
            'barang_id' => $varian->barang_id,
            'barang_varian_id' => $varian->id,
            'gudang_id' => Gudang::factory()->create()->id,
            'tanggal_masuk' => now(),
            'status' => StatusUnit::Ready,
        ], $atribut));
    }

    /** @return array<int, string> */
    private function listenersHalaman(string $kelas, User $user): array
    {
        return Livewire::actingAs($user)->test($kelas)->effects['listeners'] ?? [];
    }

    // ------------------------------------------------------------------
    // 1. Listener terpasang di kedua tabel
    // ------------------------------------------------------------------

    public function test_tabel_aset_mendengarkan_kanal_perubahan_unit(): void
    {
        $admin = User::factory()->admin()->create();

        $this->assertContains(
            self::LISTENER,
            $this->listenersHalaman(ListUnits::class, $admin),
            'Tabel Aset harus mendengarkan kanal WebSocket, bukan hanya polling.',
        );
    }

    public function test_tabel_menunggu_admin_mendengarkan_kanal_yang_sama(): void
    {
        $admin = User::factory()->admin()->create();

        $this->assertContains(
            self::LISTENER,
            $this->listenersHalaman(ListPenjualans::class, $admin),
            'Antrean admin juga harus menyegar sendiri, kalau tidak unit baru tidak terlihat.',
        );
    }

    public function test_nama_event_memakai_titik_di_depan(): void
    {
        $admin = User::factory()->admin()->create();

        $listener = collect($this->listenersHalaman(ListUnits::class, $admin))
            ->first(fn (string $l): bool => str_starts_with($l, 'echo-private:smi.unit,'));

        $this->assertNotNull($listener, 'Listener kanal smi.unit tidak terpasang.');

        [, $namaEvent] = explode(',', $listener, 2);

        // Tanpa titik, echo.js menempelkan namespace `App\Events\` sehingga nama
        // di kabel jadi "App\Events\UnitBerubah" dan tidak pernah cocok dengan
        // broadcastAs() milik event-nya. Tabel diam, tanpa error apa pun.
        $this->assertStringStartsWith(
            '.',
            $namaEvent,
            'Nama event WAJIB bertitik di depan, kalau tidak Echo menempelkan namespace.',
        );
    }

    // ------------------------------------------------------------------
    // 2. Bentuk event: privat, tanpa payload
    // ------------------------------------------------------------------

    public function test_event_disiarkan_di_kanal_privat(): void
    {
        $kanal = (string) (new UnitBerubah)->broadcastOn();

        $this->assertSame('private-smi.unit', $kanal, 'Kanal perubahan unit harus privat.');
    }

    public function test_nama_di_kabel_cocok_dengan_listener(): void
    {
        $this->assertSame('UnitBerubah', (new UnitBerubah)->broadcastAs());
    }

    /**
     * Invarian keamanan: kanal `smi.unit` dipakai bersama gudang, admin,
     * supervisor, dan marketing. Satu properti publik saja di event ini
     * (kode_gb, nama produk, nominal) langsung membocorkan data lintas-gudang
     * ke semua pemegang kanal.
     */
    public function test_event_tidak_membawa_data_unit_apa_pun(): void
    {
        $publik = collect((new \ReflectionClass(UnitBerubah::class))->getProperties(\ReflectionProperty::IS_PUBLIC))
            ->reject(fn (\ReflectionProperty $p): bool => $p->isStatic())
            ->map(fn (\ReflectionProperty $p): string => $p->getName())
            ->all();

        $this->assertSame(
            [],
            $publik,
            'UnitBerubah tidak boleh punya properti publik — isinya akan ikut terkirim ke semua penerima kanal.',
        );
    }

    // ------------------------------------------------------------------
    // 3. Semua jalur tulis memberi sinyal (bukan hanya action panel)
    // ------------------------------------------------------------------

    public function test_menyimpan_unit_memicu_sinyal(): void
    {
        Event::fake([UnitBerubah::class]);

        $this->unit();

        Event::assertDispatched(UnitBerubah::class);
    }

    public function test_mengubah_unit_memicu_sinyal(): void
    {
        $unit = $this->unit();

        Event::fake([UnitBerubah::class]);

        $unit->status = StatusUnit::Terjual;
        $unit->save();

        Event::assertDispatched(UnitBerubah::class);
    }

    public function test_menghapus_unit_memicu_sinyal(): void
    {
        $unit = $this->unit();

        Event::fake([UnitBerubah::class]);

        $unit->delete();

        Event::assertDispatched(UnitBerubah::class);
    }

    public function test_memulihkan_unit_terhapus_memicu_sinyal(): void
    {
        $unit = $this->unit();
        $unit->delete();

        Event::fake([UnitBerubah::class]);

        $unit->restore();

        Event::assertDispatched(UnitBerubah::class);
    }

    /**
     * Jalur tulis NON-panel harus ikut memberi sinyal. Kalau hook-nya dipasang
     * di action Filament saja, unit hasil impor tidak akan pernah muncul di
     * layar orang lain sampai polling 30 detik jatuh — persis keluhan yang
     * mau dihilangkan.
     */
    public function test_jalur_tulis_di_luar_panel_ikut_memicu_sinyal(): void
    {
        $varian = $this->varian();

        Event::fake([UnitBerubah::class]);

        Unit::create([
            'barang_id' => $varian->barang_id,
            'barang_varian_id' => $varian->id,
            'gudang_id' => Gudang::factory()->create()->id,
            'tanggal_masuk' => now(),
            'status' => StatusUnit::Ready,
        ]);

        Event::assertDispatched(UnitBerubah::class);
    }

    // ------------------------------------------------------------------
    // 4. Otorisasi kanal
    // ------------------------------------------------------------------

    /**
     * Nyalakan broadcaster pusher-protokol untuk tes otorisasi kanal.
     *
     * Kenapa harus dinyalakan sendiri, bukan diwarisi dari phpunit.xml:
     * phpunit.xml memin `BROADCAST_CONNECTION=null` supaya suite hermetis --
     * tidak ada tes yang boleh mengirim HTTP ke Reverb sungguhan. Tapi
     * NullBroadcaster::auth() kosong dan tidak me-return apa pun, sementara
     * Broadcaster::verifyUserCanAccessChannel() hanya meloloskan nilai truthy
     * dan hanya menolak `false` eksplisit. `null` bukan keduanya, jadi SETIAP
     * channel auth ditolak dan callback di routes/channels.php tidak pernah
     * dievaluasi.
     *
     * Jadi tes inilah yang menyalakannya, dan hanya untuk dirinya sendiri.
     *
     * `Broadcast::purge()` WAJIB: driver di-resolve sekali lalu di-cache
     * BroadcastManager. Tanpa purge, config() baru tidak berpengaruh dan tes
     * tetap memakai NullBroadcaster -- gejalanya tes merah 403 padahal kanal
     * sudah benar.
     *
     * `require routes/channels.php` juga WAJIB, dan ini jebakan yang paling
     * tidak kelihatan. `Broadcast::channel()` menulis ke properti `$channels`
     * MILIK SATU INSTANCE DRIVER (lihat BroadcastManager::__call ->
     * $this->driver()->channel(...)). Saat aplikasi boot, default-nya masih
     * `null`, jadi seluruh kanal menempel di NullBroadcaster. Begitu kita
     * pindah ke driver reverb, instance-nya BARU dan `$channels`-nya KOSONG:
     * verifyUserCanAccessChannel() tidak menemukan pola yang cocok untuk
     * `private-smi.unit`, loop-nya habis, lalu melempar AccessDeniedHttpException.
     * Gejalanya menyesatkan -- 403 untuk admin yang jelas boleh masuk, padahal
     * `routes/channels.php` sendiri benar.
     *
     * `require` (bukan `require_once`) memang disengaja: berkasnya harus
     * dieksekusi ULANG supaya kanal mendaftar ke driver yang baru. Tidak ada
     * duplikasi -- BroadcastManager::channel() menyimpannya sebagai array
     * ber-key nama kanal, jadi pendaftaran ulang menimpa, bukan menumpuk.
     *
     * Yang dipanggil hanya penandatanganan socket_id (HMAC lokal, lihat
     * PusherBroadcaster::validAuthenticationResponse). Tidak ada HTTP, jadi
     * suite tetap hermetis. Kredensial dummy-nya dari phpunit.xml.
     */
    private function aktifkanBroadcaster(): void
    {
        config([
            'broadcasting.default' => 'reverb',
            'broadcasting.connections.reverb.key' => 'test-key',
            'broadcasting.connections.reverb.secret' => 'test-secret',
            'broadcasting.connections.reverb.app_id' => 'test',
            'broadcasting.connections.reverb.options.host' => '127.0.0.1',
            'broadcasting.connections.reverb.options.port' => 8080,
            'broadcasting.connections.reverb.options.scheme' => 'http',
            'broadcasting.connections.reverb.options.useTLS' => false,
        ]);

        Broadcast::purge('reverb');

        require base_path('routes/channels.php');
    }

    private function authKanal(User $user): int
    {
        $this->aktifkanBroadcaster();

        return $this->actingAs($user)
            ->post('/broadcasting/auth', [
                'channel_name' => 'private-smi.unit',
                'socket_id' => '1234.5678',
            ])
            ->getStatusCode();
    }

    public function test_admin_boleh_mendengarkan_kanal(): void
    {
        $this->assertSame(200, $this->authKanal(User::factory()->admin()->create()));
    }

    public function test_gudang_boleh_mendengarkan_kanal(): void
    {
        $gudang = Gudang::factory()->create();
        $operator = User::factory()->gudang()->create(['gudang_id' => $gudang->id]);

        $this->assertSame(200, $this->authKanal($operator));
    }

    public function test_akun_tidak_aktif_ditolak(): void
    {
        $user = User::factory()->admin()->create(['aktif' => false]);

        $this->assertSame(403, $this->authKanal($user));
    }

    public function test_marketing_ditolak_saat_akses_panel_mati(): void
    {
        config(['smi.marketing.akses_panel' => false]);

        $this->assertSame(403, $this->authKanal(User::factory()->marketing()->create()));
    }

    public function test_marketing_diterima_saat_akses_panel_menyala(): void
    {
        config(['smi.marketing.akses_panel' => true]);

        $this->assertSame(200, $this->authKanal(User::factory()->marketing()->create()));
    }

    public function test_tamu_tidak_bisa_mendengarkan_kanal(): void
    {
        $this->aktifkanBroadcaster();

        $this->assertSame(403, $this->post('/broadcasting/auth', [
            'channel_name' => 'private-smi.unit',
            'socket_id' => '1234.5678',
        ])->getStatusCode());
    }

    // ------------------------------------------------------------------
    // 5. Refresh tidak merusak isian modal
    // ------------------------------------------------------------------

    /**
     * Ini yang membuat `$refresh` boleh dipakai sebagai listener. Kalau refresh
     * menghapus isian, listener-nya wajib ditunda selama modal terbuka —
     * dan itu perubahan desain, bukan detail.
     */
    public function test_refresh_tidak_menghapus_isian_modal(): void
    {
        $gudang = Gudang::factory()->create();
        $operator = User::factory()->gudang()->create(['gudang_id' => $gudang->id]);

        $unit = $this->unit(['gudang_id' => $gudang->id]);
        $marketing = Marketing::factory()->create();

        $page = Livewire::actingAs($operator)->test(ListUnits::class);

        $page->mountAction(TestAction::make('tandaiTerjual')->table($unit));

        $page->fillForm([
            'tgl_terjual' => '2026-01-15',
            'via' => ViaPenjualan::Regular->value,
            'marketing_id' => $marketing->id,
            'dengan_tim_leader' => false,
        ]);

        $sebelum = $page->instance()->mountedActions;

        $page->call('$refresh');

        $this->assertSame(
            $sebelum,
            $page->instance()->mountedActions,
            'Refresh dari WebSocket tidak boleh mengubah isian modal yang sedang dibuka.',
        );
    }
}
