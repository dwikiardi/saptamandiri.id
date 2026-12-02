<?php

use App\Models\User;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});

/*
| Kanal perubahan unit — pemicu refresh tabel Aset & Menunggu Proses Admin.
|
| Satu kanal untuk semua pengguna panel, dan itu disengaja: event-nya tidak
| membawa data unit sama sekali (lihat App\Events\UnitBerubah). Yang disiarkan
| hanya "ada yang berubah"; baris mana yang boleh dilihat tetap ditentukan
| `Unit::untukPengguna()` saat tabel di-render ulang.
|
| Karena itu syaratnya cukup "boleh masuk panel". Akun yang tidak boleh membuka
| panel juga tidak perlu tahu bahwa ada unit yang bergerak.
|
| Efek samping yang perlu diketahui: pemegang kanal ini bisa menghitung berapa
| kali data berubah (frekuensi, bukan isi). Untuk panel internal dengan 21 akun
| itu tidak masalah; kalau suatu saat pihak eksternal ikut memegang kanal,
| pisahkan per-role lebih dulu.
*/
Broadcast::channel('smi.unit', function (User $user): bool {
    return $user->bolehMasukPanel();
});
