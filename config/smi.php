<?php

/**
 * Setelan khusus SMI.
 *
 * Semua yang di sini bisa diubah lewat `.env` tanpa menyentuh kode — supaya
 * keputusan yang menunggu konfirmasi klien tidak perlu deploy ulang.
 */
return [

    /*
    |--------------------------------------------------------------------------
    | Akun marketing
    |--------------------------------------------------------------------------
    |
    | PLAN §7b: tahap awal dijalankan TANPA akun marketing, tetapi arsitektur
    | disiapkan supaya bisa diaktifkan tanpa mengubah skema.
    |
    | Selama `false`:
    |   - user ber-role `marketing` TIDAK bisa login ke panel
    |   - tidak ada satu pun perubahan perilaku untuk admin/supervisor/gudang
    |
    | Begitu klien mengonfirmasi, ubah `SMI_MARKETING_AKSES_PANEL=true` di
    | `.env` lalu buat user marketing lewat menu Pengguna. Tidak ada langkah
    | lain — tidak ada migrasi, tidak ada perubahan kode.
    |
    */
    'marketing' => [
        'akses_panel' => env('SMI_MARKETING_AKSES_PANEL', false),
    ],

];
