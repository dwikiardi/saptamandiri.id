<?php

namespace Tests\Feature;

use App\Enums\StatusPembayaran;
use App\Enums\StatusUnit;
use App\Enums\ViaPenjualan;
use App\Events\LoncengBerubah;
use App\Events\PemberitahuanBaru;
use App\Filament\Resources\Units\Pages\ListUnits;
use App\Models\Barang;
use App\Models\BarangVarian;
use App\Models\Gudang;
use App\Models\Marketing;
use App\Models\Unit;
use App\Models\User;
use Filament\Actions\Testing\TestAction;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\Events\BroadcastNotificationCreated;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

/**
 * Lonceng menyegar lewat WebSocket secara INLINE, bukan lewat antrean.
 *
 * Latar: notifikasi lonceng sempat terasa "tidak realtime" padahal Reverb hidup
 * dan kanal otorisasinya benar. Penyebabnya bukan koneksi, tapi JALUR: notifikasi
 * dikirim lewat `->broadcast()` + `->sendToDatabase()` bawaan Filament, dan kedua
 * kelas itu `implements ShouldQueue`, sementara `BroadcastNotificationCreated`
 * juga `implements ShouldBroadcast` (bukan `...Now`). Semuanya masuk antrean
 * lebih dulu, dan worker di host ini jalan `--sleep=3`.
 *
 * Pengukuran langsung lewat probe WebSocket, sebelum vs sesudah:
 *
 *   toast         3,57s  ->  0,53s
 *   badge lonceng tidak pernah datang  ->  0,53s
 *   (tabel, sebagai pembanding, sudah 0,46s sejak awal)
 *
 * Yang dikunci di sini adalah SIFAT JALUR-nya, bukan sekadar "event terkirim".
 * Event yang terkirim lewat antrean tetap "terkirim" — hanya 3 detik lebih
 * lambat, dan itulah bugnya. Karena itu asersi utamanya `Queue::assertNothingPushed()`.
 */
class RealtimeLoncengTest extends TestCase
{
    use RefreshDatabase;

    /** Nama event yang didengarkan blade Filament — lihat notifications.blade.php. */
    private const NAMA_TOAST = 'Illuminate\Notifications\Events\BroadcastNotificationCreated';

    /** Nama sinyal yang didengarkan blade Filament — lihat database-notifications.blade.php. */
    private const NAMA_LONCENG = 'database-notifications.sent';

    private function varian(): BarangVarian
    {
        $barang = Barang::factory()->create();

        return BarangVarian::create([
            'barang_id' => $barang->id,
            'kode_varian' => 'LN'.fake()->unique()->numberBetween(1000, 9999),
            'nama_varian' => 'Varian Lonceng',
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

    // ------------------------------------------------------------------
    // 1. Sifat jalur — inilah inti perbaikannya
    // ------------------------------------------------------------------

    /**
     * Kedua event WAJIB `ShouldBroadcastNow`.
     *
     * Kalau seseorang menggantinya jadi `ShouldBroadcast` biasa, tes ini merah —
     * dan itu memang tujuannya: `ShouldBroadcast` berarti "masuk antrean dulu",
     * yang persis mengembalikan bug 3 detik.
     */
    public function test_kedua_event_disiarkan_inline_bukan_lewat_antrean(): void
    {
        $this->assertInstanceOf(
            ShouldBroadcastNow::class,
            new LoncengBerubah(User::factory()->admin()->create()),
            'LoncengBerubah harus ShouldBroadcastNow; ShouldBroadcast biasa = lewat antrean = lambat.',
        );

        $this->assertInstanceOf(
            ShouldBroadcastNow::class,
            new PemberitahuanBaru(User::factory()->admin()->create(), []),
            'PemberitahuanBaru harus ShouldBroadcastNow; ShouldBroadcast biasa = lewat antrean = lambat.',
        );
    }

    /**
     * Regresi paling penting: mengirim notifikasi TIDAK boleh menaruh apa pun
     * di antrean.
     *
     * Dengan kode lama (`->broadcast()` + `->sendToDatabase()`), asersi ini
     * gagal: `SendQueuedNotifications` dan `BroadcastEvent` dua-duanya masuk
     * antrean. Jadi tes ini menangkap bug aslinya secara langsung.
     */
    public function test_mengirim_notifikasi_tidak_menyentuh_antrean(): void
    {
        Queue::fake();

        $gudang = Gudang::factory()->create();
        $unit = $this->unit(['gudang_id' => $gudang->id]);
        User::factory()->admin()->create();

        $operator = User::factory()->gudang()->create(['gudang_id' => $gudang->id]);
        $marketing = Marketing::factory()->create();

        Livewire::actingAs($operator)
            ->test(ListUnits::class)
            ->callAction(
                TestAction::make('tandaiTerjual')->table($unit),
                [
                    'tgl_terjual' => now()->toDateString(),
                    'via' => ViaPenjualan::Regular->value,
                    'marketing_id' => $marketing->id,
                    'dengan_tim_leader' => false,
                ],
            )
            ->assertHasNoActionErrors();

        Queue::assertNothingPushed();
    }

    // ------------------------------------------------------------------
    // 2. Nama di kabel cocok dengan yang didengarkan Filament
    // ------------------------------------------------------------------

    /**
     * Sisi klien TIDAK diubah sama sekali — jadi nama di kabel harus persis
     * yang sudah ditunggu blade Filament. Salah satu huruf saja, dan
     * listener-nya tidak pernah cocok: lonceng diam, tanpa error apa pun.
     */
    public function test_nama_di_kabel_cocok_dengan_listener_filament(): void
    {
        $user = User::factory()->admin()->create();

        $this->assertSame(
            self::NAMA_LONCENG,
            (new LoncengBerubah($user))->broadcastAs(),
            'Blade Filament mendengarkan ".database-notifications.sent".',
        );

        $this->assertSame(
            self::NAMA_TOAST,
            (new PemberitahuanBaru($user, []))->broadcastAs(),
            'Echo::notification() memetakan ke BroadcastNotificationCreated.',
        );
    }

    /**
     * Kanalnya privat dan per-pengguna. Kanal publik akan membocorkan isi
     * notifikasi ke siapa pun yang tahu app key-nya.
     */
    public function test_kanal_privat_per_pengguna(): void
    {
        $user = User::factory()->admin()->create();

        foreach ([new LoncengBerubah($user), new PemberitahuanBaru($user, [])] as $event) {
            $kanal = (string) $event->broadcastOn();

            $this->assertSame(
                'private-App.Models.User.'.$user->id,
                $kanal,
                'Nama kanal harus sama dengan Filament::getBroadcastChannel() + prefix privat.',
            );
        }
    }

    // ------------------------------------------------------------------
    // 3. Muatan di kabel
    // ------------------------------------------------------------------

    /**
     * Muatan toast WAJIB membawa `format => 'filament'`.
     *
     * `handleBroadcastNotification()` membuang notifikasi yang formatnya bukan
     * `filament` — dibuang DIAM-DIAM, tanpa error dan tanpa toast. Jadi kunci
     * ini hilang = notifikasi mendarat di browser lalu dibuang tanpa jejak.
     */
    public function test_muatan_toast_membawa_format_filament(): void
    {
        $user = User::factory()->admin()->create();
        $unit = $this->unit();

        Event::fake([PemberitahuanBaru::class, LoncengBerubah::class]);

        \App\Support\Pemberitahuan::unitMenungguAdmin($unit);

        Event::assertDispatched(
            PemberitahuanBaru::class,
            fn (PemberitahuanBaru $e): bool => ($e->broadcastWith()['format'] ?? null) === 'filament',
        );
    }

    /**
     * Sinyal lonceng TIDAK membawa muatan apa pun.
     *
     * Ini bukan kerapian. `BroadcastEvent::getPayloadFromEvent()` punya jalur
     * cadangan: tanpa `broadcastWith()`, semua properti PUBLIK event di-json dan
     * ikut terkirim. `LoncengBerubah` menyimpan model `User` utuh, jadi tanpa
     * method itu seluruh kolom user yang tidak ada di `$hidden` akan disiarkan.
     */
    public function test_sinyal_lonceng_tidak_membocorkan_model_user(): void
    {
        $user = User::factory()->admin()->create(['name' => 'Nama Rahasia']);

        $muatan = (new LoncengBerubah($user))->broadcastWith();

        $this->assertSame([], $muatan, 'Sinyal lonceng harus kosong.');
        $this->assertStringNotContainsString(
            'Nama Rahasia',
            json_encode($muatan),
            'Data user tidak boleh ikut ke kabel.',
        );
    }

    // ------------------------------------------------------------------
    // 4. Keduanya benar-benar dikirim, dan baris DB sudah ada lebih dulu
    // ------------------------------------------------------------------

    /**
     * Satu notifikasi = dua siaran + satu baris DB.
     *
     * Dua siaran karena keduanya melayani hal berbeda: toast (pojok kanan atas)
     * dan badge/daftar lonceng. Hanya mengirim salah satu membuat separuh UI
     * tetap menunggu polling 30 detik.
     */
    public function test_satu_notifikasi_mengirim_dua_siaran_dan_satu_baris_db(): void
    {
        $admin = User::factory()->admin()->create();
        $unit = $this->unit();

        Event::fake([PemberitahuanBaru::class, LoncengBerubah::class]);

        \App\Support\Pemberitahuan::unitMenungguAdmin($unit);

        Event::assertDispatchedTimes(PemberitahuanBaru::class, 1);
        Event::assertDispatchedTimes(LoncengBerubah::class, 1);

        // Baris DB harus sudah ada SAAT event disiarkan — kalau tidak, klien
        // yang menerima sinyal lalu memanggil $refresh akan menyegar ke
        // keadaan kosong dan notifikasinya tampak tidak pernah datang.
        $this->assertSame(
            1,
            $admin->refresh()->notifications()->count(),
            'Baris DB harus ditulis inline, sebelum siaran.',
        );
    }

    /**
     * Pengirim tidak menerima loncengnya sendiri, dan gudang lain tidak
     * dibanjiri. Ini mengulang batas penerima lewat jalur baru — perilaku lama
     * tidak boleh berubah saat jalur pengirimannya diganti.
     */
    public function test_batas_penerima_tetap_sama(): void
    {
        $gudang = Gudang::factory()->create();
        $unit = $this->unit(['gudang_id' => $gudang->id]);

        $admin = User::factory()->admin()->create();
        $operator = User::factory()->gudang()->create(['gudang_id' => $gudang->id]);
        $marketing = Marketing::factory()->create();

        Livewire::actingAs($operator)
            ->test(ListUnits::class)
            ->callAction(
                TestAction::make('tandaiTerjual')->table($unit),
                [
                    'tgl_terjual' => now()->toDateString(),
                    'via' => ViaPenjualan::Regular->value,
                    'marketing_id' => $marketing->id,
                    'dengan_tim_leader' => false,
                ],
            )
            ->assertHasNoActionErrors();

        $this->assertSame(1, $admin->refresh()->notifications()->count());
        $this->assertSame(0, $operator->refresh()->notifications()->count(), 'Pengirim tidak menerima loncengnya sendiri.');
    }

    /**
     * Jalur admin -> gudang juga ikut cepat, bukan cuma jalur gudang -> admin.
     */
    public function test_jalur_admin_ke_gudang_juga_inline(): void
    {
        $gudang = Gudang::factory()->create();
        $unit = $this->unit([
            'gudang_id' => $gudang->id,
            'status' => StatusUnit::MenungguAdmin,
            'via' => ViaPenjualan::Regular,
            'status_pembayaran' => StatusPembayaran::BelumTransfer,
        ]);

        $admin = User::factory()->admin()->create();
        $operator = User::factory()->gudang()->create(['gudang_id' => $gudang->id]);

        Queue::fake();
        Event::fake([PemberitahuanBaru::class, LoncengBerubah::class]);

        Livewire::actingAs($admin)
            ->test(ListUnits::class)
            ->callAction(TestAction::make('tandaiTransfer')->table($unit))
            ->assertHasNoActionErrors();

        Event::assertDispatchedTimes(PemberitahuanBaru::class, 1);
        Event::assertDispatchedTimes(LoncengBerubah::class, 1);
        Queue::assertNothingPushed();
        $this->assertSame(1, $operator->refresh()->notifications()->count());
    }

    /**
     * Kelas framework yang kita tinggalkan tetap dirujuk di tes ini supaya
     * niatnya terbaca: kita sengaja TIDAK memakai jalur bawaan itu karena
     * `ShouldBroadcast`, bukan karena salah.
     */
    public function test_alasan_meninggalkan_jalur_bawaan_filament(): void
    {
        $this->assertTrue(
            is_subclass_of(BroadcastNotificationCreated::class, \Illuminate\Contracts\Broadcasting\ShouldBroadcast::class),
            'Prasyarat diagnosa: BroadcastNotificationCreated memang ShouldBroadcast biasa (lewat antrean).',
        );

        $this->assertFalse(
            is_subclass_of(BroadcastNotificationCreated::class, ShouldBroadcastNow::class),
            'Kalau framework suatu saat mengubahnya jadi ShouldBroadcastNow, jalur kustom kita boleh ditinjau ulang.',
        );
    }
}
