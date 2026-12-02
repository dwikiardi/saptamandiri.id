<?php

namespace App\Filament\Widgets;

use App\Enums\StatusPembayaran;
use App\Enums\StatusUnit;
use App\Filament\Concerns\DengarPerubahanUnit;
use App\Models\Unit;
use App\Support\Rupiah;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

/**
 * Ringkasan aset & penjualan di dashboard (Plan §4).
 *
 * Semua angka dihitung dari tabel `units` lewat query agregat — ini pengganti
 * COUNTIFS/SUMIFS di Excel, jadi tidak ada laporan yang perlu disimpan terpisah
 * dan tidak ada angka yang bisa basi.
 *
 * Query-nya memakai scope `untukPengguna()`, sehingga staff gudang melihat
 * angka gudangnya sendiri dan admin melihat angka seluruh jaringan.
 *
 * KARTU INI IKUT BERGERAK SAAT DATA UNIT BERUBAH. Kartu angka di dashboard
 * tidak punya jalur siaran apa pun, jadi satu-satunya cara angkanya berubah
 * adalah polling bawaan `StatsOverviewWidget` (5 detik). Lima detik itu terasa
 * seperti "tidak realtime" begitu tabel Aset di halaman lain — yang menyegar
 * lewat WebSocket — berubah seketika sementara kartu ini masih menampilkan
 * angka lama. Karena itu kartu ini sekarang ikut berlangganan kanal
 * `smi.unit`, kanal yang sama dengan tabel Aset.
 *
 * Polling bawaan SENGAJA DIBIARKAN 5 detik, bukan diperpanjang: ia jaring
 * pengaman kalau Reverb mati atau WebSocket gagal tersambung. Memperpanjangnya
 * berarti memperlambat satu-satunya jalur yang tersisa saat Reverb bermasalah.
 *
 * Catatan: `Unit::saved`/`deleted` menembak siaran ini, jadi impor Excel pun
 * ikut terdeteksi — bukan hanya perubahan lewat form.
 */
class RingkasanAset extends StatsOverviewWidget
{
    use DengarPerubahanUnit;

    /**
     * WAJIB non-lazy. Widget Filament default `$isLazy = true` (lihat
     * Filament\Support\Concerns\CanBeLazy). Pada komponen lazy, Livewire v4
     * melewatkan registrasi listener di mount pertama:
     *
     *     // vendor/livewire/livewire/src/Features/SupportEvents/SupportEvents.php
     *     if ($this->storeGet('isLazyLoadMounting') === true) return;
     *
     * Akibatnya listener `echo-private` TIDAK PERNAH sampai ke browser dan
     * kartu ini tetap beku — persis keluhan "tidak realtime". Terbukti di
     * produksi: elemen widget punya `wire:poll.5s` tapi `wire:effects`-nya
     * hanya `{"returns":[null],"partials":[]}`, tanpa `listeners`.
     *
     * Test Livewire biasa TIDAK menangkap ini karena `Livewire::test()` mount
     * langsung, tidak lewat jalur lazy. Jadi jangan andalkan test saja:
     * setelah mengubah baris ini, cek `wire:effects` di browser.
     *
     * Harga yang dibayar: kartu dirender saat mount, bukan setelah placeholder.
     * Query-nya agregat dan terindeks, jadi tidak terasa.
     */
    protected static bool $isLazy = false;

    // Kartu aset berjumlah 5 (tidak habis dibagi 3), jadi widget ini WAJIB
    // dirender SETELAH widget kartu lain yang jumlahnya pas: lubang 3+2 jatuh
    // di baris paling belakang, bukan menganga di tengah.
    protected static ?int $sort = 2;

    protected function getStats(): array
    {
        $siapEdar = Unit::query()->untukPengguna()->where('status', StatusUnit::Ready);

        $jumlahAset = (clone $siapEdar)->count();
        $nilaiAset = (float) (clone $siapEdar)->sum('setor_smi');

        $menungguAdmin = Unit::query()
            ->untukPengguna()
            ->whereIn('status', [StatusUnit::Terjual, StatusUnit::MenungguAdmin])
            ->count();

        // Barang yang masuk gudang bulan ini. Dulu kartu di posisi ini menghitung
        // unit yang belum diverifikasi; sejak verifikasi barang masuk dihapus,
        // unit lahir Ready, jadi yang lebih berguna dilihat adalah arus masuknya.
        $masukBulanIni = Unit::query()
            ->untukPengguna()
            ->whereBetween('tanggal_masuk', [now()->startOfMonth(), now()->endOfMonth()])
            ->count();

        $terjualBulanIni = Unit::query()
            ->untukPengguna()
            ->whereNotNull('tgl_terjual')
            ->whereBetween('tgl_terjual', [now()->startOfMonth(), now()->endOfMonth()])
            ->count();

        $piutang = Unit::query()
            ->untukPengguna()
            ->where('status_pembayaran', StatusPembayaran::BelumTransfer);
        $jumlahPiutang = (clone $piutang)->count();
        // Memakai price_list (harga jual), bukan setor_smi. Piutang = uang yang
        // BELUM masuk ke SMI, jadi nilainya sebesar tagihan ke pembeli — sama
        // seperti sheet "Laporan Barang Piutang" di Excel (kolomnya mengambil
        // Price List, bukan Setor SMI). Dengan setor_smi, kartu ini menampilkan
        // angka 40% lebih kecil daripada halaman Laporan untuk hal yang sama;
        // dua angka berbeda untuk satu hal selalu memicu pertanyaan.
        $nilaiPiutang = (float) (clone $piutang)->sum('price_list');

        return [
            Stat::make('Aset Siap Edar', number_format($jumlahAset).' unit')
                ->description('Nilai setor SMI '.Rupiah::format($nilaiAset))
                ->descriptionIcon('heroicon-m-archive-box')
                ->color('info'),
            Stat::make('Menunggu Proses Pembayaran', number_format($menungguAdmin).' unit')
                ->description('Sudah terjual, blok admin belum lengkap')
                ->descriptionIcon('heroicon-m-clipboard-document-list')
                ->color($menungguAdmin > 0 ? 'warning' : 'gray'),
            Stat::make('Masuk Bulan Ini', number_format($masukBulanIni).' unit')
                ->description('Barang dari buffer '.now()->translatedFormat('F Y'))
                ->descriptionIcon('heroicon-m-arrow-down-tray')
                ->color($masukBulanIni > 0 ? 'info' : 'gray'),
            Stat::make('Terjual Bulan Ini', number_format($terjualBulanIni).' unit')
                ->description(now()->translatedFormat('F Y'))
                ->descriptionIcon('heroicon-m-shopping-cart')
                ->color('success'),
            Stat::make('Piutang', number_format($jumlahPiutang).' unit')
                ->description('Belum transfer · '.Rupiah::format($nilaiPiutang))
                ->descriptionIcon('heroicon-m-banknotes')
                ->color($jumlahPiutang > 0 ? 'danger' : 'gray'),
        ];
    }
}
