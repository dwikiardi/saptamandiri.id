<?php

namespace App\Filament\Resources\BufferRequests\Pages;

use App\Filament\Resources\BufferRequests\BufferRequestResource;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ListRecords;

class ListBufferRequests extends ListRecords
{
    protected static string $resource = BufferRequestResource::class;

    protected static ?string $title = 'Pengambilan Buffer Stock';

    /**
     * Dua hal yang gampang salah di sini, dan keduanya sudah terbukti di produksi:
     *
     * 1. Filament 5 TIDAK menambahkan tombol "Buat" sendiri ke halaman daftar.
     *    Setiap halaman harus mendeklarasikan getHeaderActions() miliknya. Tanpa
     *    ini halaman tampil sebagai daftar kosong tanpa satu pun jalan masuk —
     *    itulah laporan "mau ambil barang kok gabisa" dengan akun admin: menunya
     *    bisa dibuka, tapi tidak ada tombol yang bisa ditekan.
     *
     * 2. `Filament\Actions\CreateAction` TIDAK memeriksa `Resource::canCreate()`.
     *    Yang dijaga Filament hanya halaman tujuannya
     *    (`CreateRecord::mount()` → `abort_unless(..., 403)`), bukan tombolnya.
     *    Jadi kalau tombolnya dideklarasikan apa adanya, staf gudang cabang —
     *    yang memang tidak boleh mengambil barang — tetap melihat tombol
     *    "Buat Pengambilan Buffer" yang menuntunnya ke halaman 403. Itu bentuk
     *    lain dari jalan buntu yang sama, jadi visibilitasnya dikunci eksplisit
     *    ke canCreate().
     */
    protected function getHeaderActions(): array
    {
        return [
            CreateAction::make()
                ->label('Ambil Barang')
                ->icon(\Filament\Support\Icons\Heroicon::OutlinedArrowDownTray)
                ->visible(fn (): bool => BufferRequestResource::canCreate()),
        ];
    }
}
