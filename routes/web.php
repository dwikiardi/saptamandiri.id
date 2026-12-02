<?php

use App\Filament\Resources\BufferStocks\BufferStockResource;
use App\Models\BufferRequest;
use Filament\Facades\Filament;
use Illuminate\Support\Facades\Route;

// Akar domain diarahkan ke panel aplikasi. Filament sendiri yang meneruskan ke
// /app/login saat belum login, jadi tidak ada route bernama `login` yang perlu
// dibuat.
Route::redirect('/', '/app');

/**
 * Cetak Form Pengambilan Buffer Stock (Plan §2).
 *
 * Sengaja route Laravel biasa, bukan halaman Filament: halaman Filament selalu
 * dibungkus layout panel (sidebar + topbar + kartu), dan itu ikut tercetak.
 * Form ini harus keluar sebagai lembar bersih siap ditandatangani, jadi
 * tampilannya berdiri sendiri di luar panel.
 *
 * Penjagaannya TIDAK memakai middleware `auth` bawaan Laravel. Middleware itu
 * mengarahkan tamu ke route bernama `login`, dan aplikasi ini tidak punya route
 * itu — login ditangani panel Filament. Akibatnya tamu bukan diarahkan ke
 * halaman masuk, melainkan mendapat error "Route [login] not defined". Karena
 * itu tamu diarahkan manual ke halaman login panel lewat `getPanel('app')`,
 * sehingga tidak bergantung pada panel mana yang sedang aktif.
 */
Route::get('/cetak/pengambilan-buffer/{record}', function (BufferRequest $record) {
    if (! auth()->check()) {
        return redirect(Filament::getPanel('app')->getLoginUrl());
    }

    // Role yang sama dengan yang boleh membuka menu Stok Buffer. Tanpa ini,
    // siapa pun yang tahu URL-nya bisa membaca isi dokumen gudang.
    abort_unless(BufferStockResource::bolehKerjaBuffer(), 403);

    $record->load([
        'items.barang',
        'items.varian',
        'gudangBuffer',
        'gudangSiapEdar',
        'pencatat',
    ]);

    return view('cetak.pengambilan-buffer', ['record' => $record]);
})->name('pengambilan-buffer.cetak');
