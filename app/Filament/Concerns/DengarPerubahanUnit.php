<?php

namespace App\Filament\Concerns;

/**
 * Membuat tabel menyegar sendiri saat ada unit yang berubah.
 *
 * Sebelum ini tabel hanya `->poll("30s")`: status unit yang diubah orang lain
 * baru terlihat setelah menunggu sampai 30 detik — persis yang terasa "tidak
 * realtime". Trait ini menambahkan jalur WebSocket di atas polling itu.
 *
 * Polling TETAP dipasang di tabelnya, bukan digantikan. Kalau Reverb mati atau
 * WebSocket gagal tersambung, tabel masih menyegar dalam 30 detik; tidak ada
 * keadaan di mana tabel berhenti memperbarui diri sama sekali.
 *
 * Isi event-nya tidak pernah dibawa ke browser (lihat App\Events\UnitBerubah),
 * jadi yang dilakukan di sini cuma "$refresh": komponen dirender ulang, tabel
 * menanyakan ulang ke database, dan query-nya sudah tersaring
 * `Unit::untukPengguna()`. Karena itu gudang A tidak bisa melihat unit gudang B
 * walau keduanya mendengarkan kanal yang sama.
 *
 * `$refresh` dipilih ketimbang menulis method sendiri karena sudah terbukti
 * tidak menghapus isian form yang sedang dibuka di modal (lihat
 * RealtimeTabelTest) — modal "Tandai Terjual" / "Lengkapi Data" tetap utuh.
 */
trait DengarPerubahanUnit
{
    /**
     * @return array<string, string>
     */
    protected function getListeners(): array
    {
        return [
            // Titik di depan `UnitBerubah` WAJIB. Tanpa itu Echo menempelkan
            // namespace `App\Events\` (lihat format() di echo.js), sehingga
            // namanya jadi "App\Events\UnitBerubah" dan tidak pernah cocok
            // dengan `broadcastAs()` milik event-nya.
            'echo-private:smi.unit,.UnitBerubah' => '$refresh',
        ];
    }
}
