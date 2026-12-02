<?php

namespace App\Support;

use App\Enums\Role;
use App\Enums\StatusUnit;
use App\Events\LoncengBerubah;
use App\Events\PemberitahuanBaru;

use App\Filament\Resources\Units\UnitResource;
use App\Models\Unit;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Support\Icons\Heroicon;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;

/**
 * Pemberitahuan lonceng (database notification) antar-role.
 *
 * Kenapa dipusatkan di sini: alur klien punya dua titik serah-terima —
 * gudang menyerahkan unit ke admin, lalu admin mengembalikan hasilnya ke
 * gudang. Kalau tiap action menulis notifikasinya sendiri, penerima dan
 * kalimatnya cepat menyimpang antar tempat.
 *
 * Pengirim dikecualikan dari daftar penerima: orang yang baru mengerjakan
 * sesuatu tidak perlu diberi tahu bahwa dia baru mengerjakannya.
 *
 * ─────────────────────────────────────────────────────────────────────
 * DUA JALUR, DAN KEDUANYA HARUS CEPAT
 * ─────────────────────────────────────────────────────────────────────
 *
 * Satu notifikasi dikirim lewat dua jalur yang saling menutup:
 *
 * 1. BARIS DATABASE — ditulis lewat `notifyNow()`, jadi tersimpan di dalam
 *    request yang menyimpan unit. Ini yang membuat notifikasi tidak hilang
 *    kalau penerimanya sedang tidak membuka panel, atau kalau Reverb mati.
 *
 * 2. DUA SIARAN WEBSOCKET, keduanya `ShouldBroadcastNow` (inline):
 *
 *    a. `PemberitahuanBaru`  -> toast di pojok kanan atas
 *    b. `LoncengBerubah`     -> badge & daftar lonceng ikut menyegar
 *
 * ─────────────────────────────────────────────────────────────────────
 * KENAPA TIDAK MEMAKAI `->broadcast()` + `->sendToDatabase()` BAWAAN FILAMENT
 * ─────────────────────────────────────────────────────────────────────
 *
 * Keduanya tetap BENAR, tapi TIDAK CEPAT, dan itu terukur:
 *
 * - `Notification::broadcast()` mengirim `BroadcastNotification`, dan
 *   `Notification::sendToDatabase()` mengirim `DatabaseNotification`. Kedua
 *   kelas itu `implements ShouldQueue`.
 * - Jalur siarannya sendiri (`BroadcastNotificationCreated`) juga
 *   `implements ShouldBroadcast`, bukan `ShouldBroadcastNow` — jadi framework
 *   mendorongnya ke ANTREAN lebih dulu (`BroadcastManager::queue()` -> `pushOn()`).
 * - Worker di host ini jalan `queue:work --sleep=3`. Hasil pengukuran langsung
 *   lewat probe WebSocket: toast mendarat dalam **3,57 detik**, sementara
 *   tabel (yang memakai `ShouldBroadcastNow`) mendarat dalam **0,46 detik**.
 *   Selisih itulah yang terasa sebagai "lonceng tidak realtime".
 *
 * `sendToDatabase($penerima)` tanpa argumen kedua juga TIDAK mengirim sinyal
 * `database-notifications.sent` sama sekali (`$isEventDispatched` default
 * `false`), padahal blade Filament hanya menyegarkan daftar lonceng saat
 * menerima sinyal itu. Tanpa `LoncengBerubah`, badge lonceng tetap diam
 * sampai polling 30 detik jatuh — walau toastnya sudah muncul.
 *
 * Jadi urutan pemanggilan di `kirimKe()` penting dan sengaja begitu:
 * BARIS DATABASE dulu, baru siaran. Dengan begitu saat klien menerima sinyal
 * dan memanggil `$refresh`, barisnya sudah pasti ada.
 *
 * Polling 30 detik di `AdminPanelProvider` TETAP dipasang sebagai jaring
 * pengaman: kalau Reverb mati, `ShouldRescue` menelan kegagalan siaran dan
 * barisnya tetap terkirim lewat polling. Tidak ada notifikasi yang lenyap,
 * hanya lebih lambat.
 */
final class Pemberitahuan
{
    /**
     * Gudang baru menandai unit terjual — admin & supervisor perlu memproses.
     */
    public static function unitMenungguAdmin(Unit $unit): void
    {
        $penerima = self::penerima([Role::SuperAdmin, Role::Admin]);

        if ($penerima->isEmpty()) {
            return;
        }

        $asal = $unit->gudang?->nama ?? 'gudang tidak diketahui';

        self::kirimKe(
            Notification::make()
                ->title("Unit {$unit->kode_gb} menunggu diproses")
                ->body("Ditandai terjual oleh {$asal} — jalur ".($unit->via?->getLabel() ?? '-').'. Lengkapi data penjualannya.')
                ->icon(Heroicon::OutlinedClipboardDocumentList)
                ->warning()
                ->actions([
                    Action::make('proses')
                        ->label('Proses sekarang')
                        ->url(UnitResource::getUrl('index')),
                ]),
            $penerima,
        );
    }

    /**
     * Admin sudah melengkapi data penjualan — gudang perlu tahu unitnya selesai.
     */
    public static function unitSelesai(Unit $unit): void
    {
        $penerima = self::penerima([Role::Gudang], $unit->gudang_id);

        if ($penerima->isEmpty()) {
            return;
        }

        $selesai = $unit->status === StatusUnit::Completed;

        self::kirimKe(
            Notification::make()
                ->title($selesai
                    ? "Unit {$unit->kode_gb} selesai diproses admin"
                    : "Data unit {$unit->kode_gb} diperbarui admin")
                ->body($selesai
                    ? 'Blok penjualan sudah lengkap. Tidak ada tindakan lanjutan untuk gudang.'
                    : 'Masih ada kolom wajib yang kosong, unit tetap di antrean admin.')
                ->icon($selesai ? Heroicon::OutlinedCheckCircle : Heroicon::OutlinedExclamationTriangle)
                ->status($selesai ? 'success' : 'warning')
                ->actions([
                    Action::make('lihat')
                        ->label('Lihat unit')
                        ->url(UnitResource::getUrl('index')),
                ]),
            $penerima,
        );
    }

    /**
     * Sales menyerahkan transfer — giliran admin memverifikasi.
     */
    public static function transferDiajukan(Unit $unit): void
    {
        $penerima = self::penerima([Role::SuperAdmin, Role::Admin]);

        if ($penerima->isEmpty()) {
            return;
        }

        self::kirimKe(
            Notification::make()
                ->title("Transfer unit {$unit->kode_gb} menunggu verifikasi")
                ->body('Sales sudah menandai transfer. Periksa bukti & lengkapi blok admin.')
                ->icon(Heroicon::OutlinedClipboardDocumentList)
                ->warning()
                ->actions([
                    Action::make('proses')
                        ->label('Proses sekarang')
                        ->url(PenjualanResource::getUrl('index')),
                ]),
            $penerima,
        );
    }

    /**
     * Transfer sudah dikonfirmasi diterima SMI — gudang & sales yang
     * bersangkutan perlu tahu pennyanya beres.
     */
    public static function transferDiterima(Unit $unit): void
    {
        // Gudang terikat `gudang_id`; sales terikat `marketing_id`. Dua
        // scope berbeda, jadi dikumpulkan terpisah — `penerima()` menyaring
        // per gudang dan akan membuang akun sales (mereka tanpa gudang_id).
        $penerima = self::penerima([Role::Gudang], $unit->gudang_id)
            ->merge(self::penerima([Role::Marketing]))
            ->filter(fn (User $user): bool => self::salesUnitIni($user, $unit))
            ->values();

        if ($penerima->isEmpty()) {
            return;
        }

        self::kirimKe(
            Notification::make()
                ->title("Transfer unit {$unit->kode_gb} sudah diterima")
                ->body('Admin menandai pembayaran unit ini lunas.')
                ->icon(Heroicon::OutlinedBanknotes)
                ->success(),
            $penerima,
        );
    }

    /**
     * Penandaan terjual dibatalkan — unit kembali Ready, gudang perlu tahu.
     */
    public static function terjualDibatalkan(Unit $unit): void
    {
        $penerima = self::penerima([Role::Gudang], $unit->gudang_id);

        if ($penerima->isEmpty()) {
            return;
        }

        self::kirimKe(
            Notification::make()
                ->title("Status terjual {$unit->kode_gb} dibatalkan")
                ->body('Unit kembali berstatus Ready di gudang.')
                ->icon(Heroicon::OutlinedArrowUturnLeft)
                ->warning()
                ->actions([
                    Action::make('lihat')
                        ->label('Lihat unit')
                        ->url(UnitResource::getUrl('index')),
                ]),
            $penerima,
        );
    }

    /**
     * Pengiriman ekspedisi dilaporkan: ada unit laku — admin & supervisor
     * perlu memproses penjualannya (blok admin) dan menagih setoran sales.
     */
    public static function pengirimanLapor(\App\Models\Pengiriman $pengiriman, ?User $pengirim = null): void
    {
        $penerima = self::penerima([Role::SuperAdmin, Role::Admin]);

        if ($penerima->isEmpty()) {
            return;
        }

        self::kirimKe(
            Notification::make()
                ->title("Pengiriman {$pengiriman->no} dilaporkan")
                ->body("{$pengiriman->totalLaku()} dari {$pengiriman->totalDikirim()} unit laku. Masuk antrean setoran sales.")
                ->icon(Heroicon::OutlinedTruck)
                ->success(),
            $penerima,
        );
    }

    /**
     * Setoran sales ditandai lunas — gudang perlu tahu unitnya beres.
     */
    public static function setoranLunas(\App\Models\Setoran $setoran, ?User $pengirim = null): void
    {
        $penerima = self::penerima([Role::SuperAdmin, Role::Admin]);

        // Sales pemilik GB selalu diberi tahu, termasuk saat admin yang
        // mencatat: dia hanya bisa melihat, jadi pemberitahuan ini satu-satunya
        // tanda bahwa uangnya sudah masuk ke buku.
        $marketingId = $setoran->marketing_id
            ?? ($pengirim instanceof User && $pengirim->role === Role::Marketing ? $pengirim->marketing_id : null);

        if ($marketingId !== null) {
            $marketingUsers = User::query()
                ->where('role', Role::Marketing->value)
                ->where('marketing_id', $marketingId)
                ->where('aktif', true)
                ->get();
            $penerima = $penerima->merge($marketingUsers)->values();
        }

        if ($penerima->isEmpty()) {
            return;
        }

        self::kirimKe(
            Notification::make()
                ->title("Setoran {$setoran->no} lunas")
                ->body("{$setoran->jumlah_gb} GB senilai " . \App\Support\Rupiah::format($setoran->total) . ' sudah diterima admin.')
                ->icon(Heroicon::OutlinedBanknotes)
                ->success(),
            $penerima,
        );
    }

    /**
     * Kirim satu notifikasi ke semua penerima: baris DB inline, lalu dua siaran inline.
     *
     * Urutannya bukan gaya-gayaan. Siaran `LoncengBerubah` membuat klien
     * memanggil `$refresh`, yang langsung menanyakan ulang daftar notifikasi
     * ke database. Kalau barisnya belum ditulis, yang terjadi adalah lonceng
     * menyegar ke keadaan kosong — terlihat seperti notifikasi tidak pernah
     * datang, padahal baru saja dikirim.
     *
     * @param  Collection<int, User>  $penerima
     */
    private static function kirimKe(Notification $notification, Collection $penerima): void
    {
        foreach ($penerima as $user) {
            // 1. Baris database — `notifyNow()` melewati antrean sepenuhnya,
            //    jadi tersimpan di dalam request ini juga.
            $user->notifyNow($notification->toDatabase());

            // 2. Toast. Muatannya diambil dari `toBroadcast()->data`, BUKAN
            //    disusun ulang di sini — supaya kunci `format => 'filament'`
            //    yang wajib ada (kalau tidak, `handleBroadcastNotification()`
            //    membuangnya diam-diam tanpa error) tidak mungkin lupa dipasang.
            PemberitahuanBaru::dispatch($user, $notification->toBroadcast()->data);

            // 3. Sinyal badge & daftar lonceng. Nama di kabelnya
            //    `database-notifications.sent` — persis yang sudah didengarkan
            //    blade Filament, jadi sisi klien tidak perlu diubah.
            LoncengBerubah::dispatch($user);
        }
    }

    /**
     * Saring penerima transfer-diterima: gudang sudah di-scope oleh
     * `penerima()`, sales hanya yang memegang unit ini.
     */
    private static function salesUnitIni(User $user, Unit $unit): bool
    {
        if ($user->role === Role::Gudang) {
            return true;
        }

        return $user->role === Role::Marketing
            && $unit->marketing_id !== null
            && $user->marketing_id === $unit->marketing_id;
    }

    /**
     * Ambil daftar penerima: user aktif dengan role tertentu, minus pengirim.
     *
     * `$gudangId` diisi hanya untuk role yang terikat gudang. Kalau null,
     * pengiriman dibatalkan alih-alih dikirim ke SEMUA gudang — notifikasi
     * gudang lain justru jadi gangguan.
     *
     * @param  array<int, Role>  $role
     * @return Collection<int, User>
     */
    private static function penerima(array $role, ?int $gudangId = null): Collection
    {
        $butuhGudang = in_array(Role::Gudang, $role, true);

        if ($butuhGudang && $gudangId === null) {
            return User::query()->whereRaw('1 = 0')->get();
        }

        $pengirim = Auth::user();

        return User::query()
            ->whereIn('role', array_map(fn (Role $r): string => $r->value, $role))
            ->where('aktif', true)
            ->when($butuhGudang, fn ($q) => $q->where('gudang_id', $gudangId))
            ->get()
            ->reject(fn (User $user): bool => $pengirim instanceof User && $user->is($pengirim))
            ->values();
    }
}
