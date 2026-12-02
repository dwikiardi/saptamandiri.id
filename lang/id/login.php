<?php

/*
|--------------------------------------------------------------------------
| Baris Bahasa Halaman Login
|--------------------------------------------------------------------------
|
| Dipakai App\Filament\Auth\Login untuk menjelaskan MENGAPA login ditolak,
| ketika sebabnya bukan kredensial yang salah.
|
| Sebab kredensial (username tidak dikenal / sandi salah) sengaja TIDAK
| punya baris di sini: pesannya harus satu dan sama supaya panel tidak bisa
| dipakai menebak akun mana yang ada. Lihat lang/id/auth.php -> 'failed'.
|
*/

return [

    'nonaktif' => 'Akun Anda tidak aktif. Silakan hubungi admin.',

    'tanpa_akses' => 'Akun Anda belum memiliki akses ke panel. Silakan hubungi admin.',

];
