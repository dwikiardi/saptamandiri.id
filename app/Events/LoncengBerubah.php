<?php

namespace App\Events;

use App\Models\User;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Sinyal "lonceng perlu dibaca ulang" untuk SATU pengguna.
 *
 * Kenapa event ini ada, padahal Filament sudah punya
 * `Filament\Notifications\Events\DatabaseNotificationsSent`:
 *
 * Event bawaan itu `implements ShouldBroadcast` — bukan `ShouldBroadcastNow`.
 * Artinya setiap kali dikirim, framework mendorongnya ke ANTREAN lebih dulu
 * (`BroadcastManager::queue()` -> `pushOn()`), lalu menunggu `queue:work`
 * mengambilnya. Worker di host ini jalan dengan `--sleep=3`, jadi sinyalnya
 * baru mendarat ~3 detik kemudian — terukur 3,57 detik. Persis yang membuat
 * lonceng terasa "tidak realtime" walau WebSocket-nya hidup.
 *
 * Event ini memakai `ShouldBroadcastNow`, jadi disiarkan DI DALAM request yang
 * menyimpan unit. Jalur yang sama sudah dipakai `App\Events\UnitBerubah` untuk
 * tabel, dan di sana terukur 0,46 detik. Dua jalur realtime di aplikasi ini
 * sekarang punya sifat latensi yang sama.
 *
 * `broadcastAs()` SENGAJA persis sama dengan nama yang didengarkan Filament.
 * Lihat `vendor/filament/notifications/resources/views/database-notifications.blade.php`:
 *
 *     window.Echo.private(@js($broadcastChannel))
 *         .listen('.database-notifications.sent', () => $wire.call('$refresh'))
 *
 * Jadi kita tidak menulis ulang sisi klien — kita hanya memastikan sinyalnya
 * datang lewat jalur cepat, dengan nama yang sudah ditunggu blade itu.
 *
 * `ShouldRescue`: kegagalan siaran ditelan (masuk log). Menyimpan unit TIDAK
 * BOLEH gagal hanya karena Reverb kebetulan mati. Kalau siaran gagal, baris
 * notifikasi sudah terlanjur tersimpan di database dan polling 30 detik di
 * AdminPanelProvider tetap menyusulnya — jadi tidak ada notifikasi yang hilang,
 * hanya lebih lambat.
 */
final class LoncengBerubah implements ShouldBroadcastNow, ShouldRescue
{
    use Dispatchable;

    public function __construct(public User $pengguna) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('App.Models.User.'.$this->pengguna->getKey());
    }

    public function broadcastAs(): string
    {
        return 'database-notifications.sent';
    }

    /**
     * Muatan di kabel: KOSONG.
     *
     * Ini bukan sekadar kerapian. `BroadcastEvent::getPayloadFromEvent()`
     * punya jalur cadangan: kalau event tidak punya `broadcastWith()`, semua
     * properti PUBLIK-nya di-json dan ikut terkirim. Tanpa method ini,
     * `$pengguna` (model User utuh) akan disiarkan ke kanal itu — setiap
     * kolom yang tidak ada di `$hidden` ikut keluar, padahal penerimanya
     * hanya perlu tahu "ada yang berubah".
     *
     * Yang dibutuhkan klien cuma pemicu; isinya dia ambil sendiri lewat
     * query yang sudah tersaring per-pengguna.
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [];
    }
}
