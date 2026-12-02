<?php

namespace App\Filament\Widgets;

use App\Filament\Resources\BufferStocks\BufferStockResource;
use App\Models\BufferStock;
use App\Models\BufferStockMovement;
use App\Enums\TipeMutasiBuffer;
use App\Support\Rupiah;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Kartu "Total Aset Buffer Stock" di dashboard (Plan §2).
 *
 * Ini angka yang di Excel ditulis di sheet terpisah ("total jumlah Aset buffer
 * stock"): berapa pcs yang masih menumpuk di transit dan berapa nilainya.
 *
 * Bedanya dengan versi Excel: angkanya dihitung dari database, jadi ia berubah
 * begitu ada stok masuk atau pengambilan — tidak ada lagi dua file yang harus
 * dicocokkan. Kartu ini juga menyegar sendiri (polling bawaan
 * StatsOverviewWidget, 5 detik), jadi angka di dashboard tidak pernah ketinggalan
 * dari halaman Stok Buffer.
 */
class RingkasanBuffer extends StatsOverviewWidget
{
    // 3 kartu = satu baris penuh, jadi widget ini harus mendahului
    // RingkasanAset (5 kartu) supaya sisa 2 kartu aset jatuh di paling bawah.
    protected static ?int $sort = 1;

    /**
     * Sengaja non-lazy, mengikuti RingkasanAset.
     *
     * Widget Filament default `$isLazy = true`: kartunya baru dimuat saat masuk
     * viewport, jadi sebelum di-scroll yang tampil kerangka "Memuat...". Itu
     * bukan kerusakan — chart "Barang per Brand" di dasbor yang sama juga lazy
     * dan terisi normal begitu terlihat.
     *
     * Tetap dipilih non-lazy karena kartu ini adalah angka yang dicari orang
     * lebih dulu (total pcs + nilainya): dirender di server berarti angkanya
     * sudah ada di HTML sejak awal — tidak menunggu scroll, tidak berkedip
     * "Memuat...", dan tetap terbaca saat JS belum jalan. Polling 5 detik
     * bawaan StatsOverviewWidget tetap menyegarkan angkanya.
     */
    protected static bool $isLazy = false;

    /**
     * Marketing tidak bekerja dengan buffer — kartunya tidak ditampilkan
     * sama sekali, bukan sekadar menampilkan nol.
     */
    public static function canView(): bool
    {
        return BufferStockResource::bolehKerjaBuffer();
    }

    protected function getStats(): array
    {
        $totalPcs = (int) BufferStock::query()->sum('qty');

        // Nilai stok dihitung per baris karena harganya ada di varian, bukan di
        // baris stok. Memakai harga master SAAT INI: pertanyaannya "berapa nilai
        // barang yang masih di transit hari ini", bukan laporan historis.
        $nilai = (float) BufferStock::query()
            ->join('barang_varians', 'barang_varians.id', '=', 'buffer_stocks.barang_varian_id')
            ->selectRaw('COALESCE(SUM(buffer_stocks.qty * barang_varians.price_list), 0) as total')
            ->value('total');

        $varianKosong = BufferStock::query()->where('qty', '<=', 0)->count();

        $keluarBulanIni = (int) BufferStockMovement::query()
            ->where('tipe', TipeMutasiBuffer::Keluar)
            ->whereBetween('tanggal', [now()->startOfMonth(), now()->endOfMonth()])
            ->sum('qty');

        return [
            Stat::make('Total Aset Buffer Stock', number_format($totalPcs).' pcs')
                ->description('Nilai '.Rupiah::format($nilai))
                ->descriptionIcon('heroicon-m-truck')
                ->color('warning'),
            Stat::make('Keluar ke Siap Edar Bulan Ini', number_format($keluarBulanIni).' pcs')
                ->description(now()->translatedFormat('F Y'))
                ->descriptionIcon('heroicon-m-arrows-right-left')
                ->color('info'),
            Stat::make('Varian Kosong', number_format($varianKosong).' baris')
                ->description($varianKosong > 0 ? 'Perlu ditambah stok dari pabrik' : 'Semua varian berisi')
                ->descriptionIcon('heroicon-m-exclamation-triangle')
                ->color($varianKosong > 0 ? 'danger' : 'success'),
        ];
    }
}
