<?php

namespace App\Events;

use Illuminate\Broadcasting\PrivateChannel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcastNow;
use Illuminate\Contracts\Broadcasting\ShouldRescue;
use Illuminate\Foundation\Events\Dispatchable;

/**
 * Sinyal "ada unit yang berubah" untuk tabel panel Aset & Menunggu Proses Pembayaran.
 *
 * SENGAJA TIDAK MEMBAWA DATA UNIT APA PUN.
 *
 * Event ini disiarkan ke SATU kanal untuk semua pengguna panel, sementara batas
 * visibilitas data diatur `Unit::untukPengguna()` — gudang A tidak boleh melihat
 * unit gudang B, marketing hanya melihat penjualannya sendiri. Kalau payload-nya
 * berisi `kode_gb`, nama produk, atau angka uang, batas itu jebol lewat
 * WebSocket: penerima tinggal membaca payload tanpa melewati query tersaring.
 *
 * Isinya karena itu hanya pemicu: "ada yang berubah, ambil ulang datanya".
 * Penyaringan tetap dikerjakan server saat tabel di-render ulang, jadi pengguna
 * hanya pernah melihat baris yang memang haknya.
 *
 * `ShouldBroadcastNow` + `ShouldRescue`, bukan `ShouldBroadcast` biasa:
 *
 * - Now    -> dikirim di dalam request yang menyimpan unit. Lewat antrean ada
 *             jeda worker, jadi tabel penerima tetap terasa tidak realtime
 *             walau WebSocket-nya hidup.
 * - Rescue -> kegagalan siaran ditelan. Menyimpan unit TIDAK BOLEH gagal hanya
 *             karena Reverb kebetulan mati; kegagalannya masuk log, bukan ke
 *             wajah operator.
 *
 * Sengaja TIDAK memakai `ShouldDispatchAfterCommit`. Menundanya ke commit
 * menambah satu jalur yang bisa gagal diam-diam, dan gejalanya (tabel tidak
 * bergerak) jauh lebih sulit dilacak daripada satu refresh berlebih saat
 * transaksi di-rollback — refresh berlebih cuma memuat ulang halaman.
 */
final class UnitBerubah implements ShouldBroadcastNow, ShouldRescue
{
    use Dispatchable;

    public function broadcastOn(): PrivateChannel
    {
        return new PrivateChannel('smi.unit');
    }

    public function broadcastAs(): string
    {
        return 'UnitBerubah';
    }
}
