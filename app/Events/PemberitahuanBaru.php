<?php

namespace App\Events;

use App\Models\User;
use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Toast lonceng (pojok kanan atas) untuk SATU pengguna — versi INLINE.
 *
 * Kenapa tidak memakai `Illuminate\Notifications\Events\BroadcastNotificationCreated`
 * langsung (yang dikirim `Filament\Notifications\Notification::broadcast()`):
 *
 * Event framework itu `implements ShouldBroadcast`, bukan `ShouldBroadcastNow`.
 * Jalurnya selalu lewat antrean, jadi toastnya baru muncul setelah `queue:work`
 * mengambil job — terukur 3,57 detik pada worker dengan `--sleep=3`. Itu sebabnya
 * lonceng terasa "tidak realtime" sementara tabel sudah bergerak dalam 0,46 detik.
 *
 * `broadcastAs()` di bawah SENGAJA memakai nama kelas framework itu, karena
 * itulah nama yang didengarkan Filament di
 * `vendor/filament/notifications/resources/views/notifications.blade.php`:
 *
 *     window.Echo.private(@js($broadcastChannel)).notification((notification) => {
 *         $wire.handleBroadcastNotification(notification)
 *     })
 *
 * `.notification()` milik Echo memetakan ke
 * `.Illuminate\Notifications\Events\BroadcastNotificationCreated` (lihat
 * `notification()` di echo.js). Jadi sisi klien tidak perlu diubah sama sekali;
 * yang berubah hanya jalur pengirimannya — dari antrean ke inline.
 *
 * `ShouldRescue` dengan alasan yang sama seperti `App\Events\LoncengBerubah`:
 * Reverb yang mati tidak boleh menggagalkan penyimpanan unit.
 */
final class PemberitahuanBaru implements ShouldBroadcastNow, ShouldRescue
{
    use Dispatchable;

    /**
     * @param  array<string, mixed>  $data  Muatan notifikasi Filament (sudah berisi `format => 'filament'`).
     */
    public function __construct(
        public User $pengguna,
        public array $data,
    ) {}

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('App.Models.User.'.$this->pengguna->getKey());
    }

    public function broadcastAs(): string
    {
        return 'Illuminate\Notifications\Events\BroadcastNotificationCreated';
    }

    /**
     * Yang dikirim adalah muatan notifikasi Filament apa adanya.
     *
     * `format => 'filament'` WAJIB ada di dalamnya: `handleBroadcastNotification()`
     * di sisi Livewire membuang notifikasi yang formatnya bukan `filament`
     * (`if (($notification['format'] ?? null) !== 'filament') return;`) —
     * dibuang DIAM-DIAM, tanpa error, tanpa toast. Karena itu
     * `Pemberitahuan` mengambil muatan dari `toBroadcast()->data` (bukan
     * menyusun array sendiri), supaya kunci itu tidak mungkin lupa dipasang.
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return $this->data;
    }
}
