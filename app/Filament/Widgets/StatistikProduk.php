<?php

namespace App\Filament\Widgets;

use App\Models\Barang;
use App\Models\BarangVarian;
use App\Models\User;
use Filament\Widgets\StatsOverviewWidget as BaseWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Ringkasan master data produk (Plan §B4).
 *
 * Hanya ditampilkan untuk role yang memang berwenang atas master data
 * (Admin & Supervisor). Role gudang/marketing tidak menerima data di luar
 * wewenangnya — sejalan dengan trait AksesMaster.
 */
class StatistikProduk extends BaseWidget
{
    /**
     * Dirender SEBELUM RingkasanAset (sort 1) supaya kartu Dasbor tersusun
     * 3-3-2: widget ini 3 kartu (satu baris penuh), RingkasanAset 5 kartu
     * (3 di baris berikutnya + 2 sisa). Urutan terbalik menghasilkan 3-2-3.
     */
    protected static ?int $sort = 0;

    public static function canView(): bool
    {
        $user = auth()->user();

        return $user instanceof User && $user->bolehLihatSemua();
    }

    /**
     * @return array<int, Stat>
     */
    protected function getStats(): array
    {
        $totalProduk = Barang::query()->count();
        $produkAktif = Barang::query()->where('aktif', true)->count();
        $produkNonaktif = $totalProduk - $produkAktif;
        $totalVarian = BarangVarian::query()->count();
        $totalBrand = Barang::query()->distinct()->count('brand');

        return [
            Stat::make('Total Barang', (string) $totalProduk)
                ->description($produkNonaktif > 0
                    ? $produkAktif.' aktif, '.$produkNonaktif.' non-aktif'
                    : 'Seluruhnya aktif')
                ->descriptionIcon('heroicon-m-check-circle')
                ->color($produkNonaktif > 0 ? 'warning' : 'success'),

            Stat::make('Total Varian', (string) $totalVarian)
                ->description('Mencakup seluruh ukuran')
                ->descriptionIcon('heroicon-m-squares-2x2')
                ->color('info'),

            Stat::make('Jumlah Brand', (string) $totalBrand)
                ->description('Brand terdaftar')
                ->descriptionIcon('heroicon-m-tag')
                ->color('gray'),
        ];
    }
}
