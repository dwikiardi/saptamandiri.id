<?php

namespace App\Support\Laporan;

use Illuminate\Support\Collection;

/**
 * Definisi 12 laporan (Plan §4).
 *
 * Satu laporan = judul + daftar kolom + baris data. Bentuk ini dipakai dua
 * kali: sekali untuk merender HTML di panel, sekali untuk menulis XLSX — jadi
 * angka di layar dan di file ekspor tidak mungkin berbeda.
 *
 * Tiap kolom punya `tipe` untuk format angka (teks / pcs / rupiah / persen) dan
 * `total` untuk menentukan apakah kolom itu dijumlahkan di footer.
 */
class DefinisiLaporan
{
    public const KELOMPOK_STOK = 'Stok & Aset';

    public const KELOMPOK_SALES = 'Penjualan';

    public const KELOMPOK_DETAIL = 'Detail & Target';

    public function __construct(private readonly LaporanService $service) {}

    /**
     * Daftar laporan yang tersedia: kunci => label.
     *
     * @return array<string, array{label: string, kelompok: string}>
     */
    public static function daftar(): array
    {
        return [
            'total-aset' => ['label' => 'Total Aset per Gudang', 'kelompok' => self::KELOMPOK_STOK],
            'kartu-stok' => ['label' => 'Kartu Stok per Barang', 'kelompok' => self::KELOMPOK_STOK],
            'barang-terjual' => ['label' => 'Barang Terjual per Kode & Size', 'kelompok' => self::KELOMPOK_STOK],
            'piutang' => ['label' => 'Laporan Barang Piutang', 'kelompok' => self::KELOMPOK_STOK],

            'matriks-marketing' => ['label' => 'Penjualan Marketing (Terjual & Tersetor)', 'kelompok' => self::KELOMPOK_SALES],
            'sales-nasional' => ['label' => 'Sales Bulanan Nasional per Daerah', 'kelompok' => self::KELOMPOK_SALES],
            'sales-bulanan' => ['label' => 'Sales Marketing Bulan ke Bulan', 'kelompok' => self::KELOMPOK_SALES],
            'sales-tahunan' => ['label' => 'Sales Tahunan Nasional', 'kelompok' => self::KELOMPOK_SALES],

            'admin-sales' => ['label' => 'Admin Laporan Sales Bulanan', 'kelompok' => self::KELOMPOK_DETAIL],
            'cabang-bali' => ['label' => 'Laporan Cabang Bali', 'kelompok' => self::KELOMPOK_DETAIL],
            'marketing-tahunan' => ['label' => 'Sales Marketing Tahun ke Tahun', 'kelompok' => self::KELOMPOK_DETAIL],
            'target' => ['label' => 'Target vs Realisasi', 'kelompok' => self::KELOMPOK_DETAIL],
        ];
    }

    /**
     * Bangun satu laporan siap render.
     *
     * @return array{judul: string, kelompok: string, kolom: array<int, array<string, mixed>>, baris: Collection<int, array<string, mixed>>, catatan: ?string}
     */
    public function bangun(string $kunci, FilterLaporan $f): array
    {
        $daftar = self::daftar();

        if (! isset($daftar[$kunci])) {
            $kunci = 'total-aset';
        }

        $laporan = match ($kunci) {
            'total-aset' => $this->totalAset($f),
            'kartu-stok' => $this->kartuStok($f),
            'barang-terjual' => $this->barangTerjual($f),
            'piutang' => $this->piutang($f),
            'matriks-marketing' => $this->matriksMarketing($f),
            'sales-nasional' => $this->salesNasional($f),
            'sales-bulanan' => $this->salesBulanan($f),
            'sales-tahunan' => $this->salesTahunan($f),
            'admin-sales' => $this->adminSales($f),
            'cabang-bali' => $this->cabangBali($f),
            'marketing-tahunan' => $this->marketingTahunan($f),
            'target' => $this->target($f),
        };

        $laporan['kelompok'] = $daftar[$kunci]['kelompok'];

        return $laporan;
    }

    // -----------------------------------------------------------------

    /**
     * @return array{judul: string, kolom: array<int, array<string, mixed>>, baris: Collection<int, array<string, mixed>>, catatan: ?string}
     */
    private function totalAset(FilterLaporan $f): array
    {
        return [
            'judul' => 'Total Aset Gudang Siap Edar',
            'catatan' => 'Hanya unit berstatus "siap edar" (belum terjual). Nilai memakai snapshot harga unit.',
            'kolom' => [
                ['label' => 'Lokasi Gudang', 'kunci' => 'gudang', 'tipe' => 'teks'],
                ['label' => 'Total Pcs', 'kunci' => 'pcs', 'tipe' => 'pcs', 'total' => true],
                ['label' => 'Harga Pricelist', 'kunci' => 'price_list', 'tipe' => 'rupiah', 'total' => true],
                ['label' => 'Setor SMI', 'kunci' => 'setor_smi', 'tipe' => 'rupiah', 'total' => true],
                ['label' => 'Harga Pokok', 'kunci' => 'harga_pokok', 'tipe' => 'rupiah', 'total' => true],
                ['label' => 'Potensi Profit', 'kunci' => 'profit_smi', 'tipe' => 'rupiah', 'total' => true],
            ],
            'baris' => $this->service->totalAsetPerGudang($f),
        ];
    }

    /**
     * @return array{judul: string, kolom: array<int, array<string, mixed>>, baris: Collection<int, array<string, mixed>>, catatan: ?string}
     */
    private function kartuStok(FilterLaporan $f): array
    {
        return [
            'judul' => 'Kartu Stok per Barang',
            'catatan' => 'Masuk = seluruh unit tercatat. Keluar = unit terjual. Stok akhir = unit yang belum terjual, beserta nilai asetnya.',
            'kolom' => [
                ['label' => 'Nama Barang', 'kunci' => 'barang', 'tipe' => 'teks'],
                ['label' => 'Masuk', 'kunci' => 'masuk', 'tipe' => 'pcs', 'total' => true],
                ['label' => 'Keluar', 'kunci' => 'keluar', 'tipe' => 'pcs', 'total' => true],
                ['label' => 'Stok Akhir', 'kunci' => 'stok_akhir', 'tipe' => 'pcs', 'total' => true],
                ['label' => 'Nilai Pricelist', 'kunci' => 'nilai_price_list', 'tipe' => 'rupiah', 'total' => true],
                ['label' => 'Nilai Setor SMI', 'kunci' => 'nilai_setor', 'tipe' => 'rupiah', 'total' => true],
                ['label' => 'Nilai HPP', 'kunci' => 'nilai_hpp', 'tipe' => 'rupiah', 'total' => true],
                ['label' => 'Potensi Profit', 'kunci' => 'potensi_profit', 'tipe' => 'rupiah', 'total' => true],
            ],
            'baris' => $this->service->kartuStok($f),
        ];
    }

    /**
     * @return array{judul: string, kolom: array<int, array<string, mixed>>, baris: Collection<int, array<string, mixed>>, catatan: ?string}
     */
    private function barangTerjual(FilterLaporan $f): array
    {
        $kolom = [
            ['label' => 'Kode Varian', 'kunci' => 'kode_varian', 'tipe' => 'teks'],
            ['label' => 'Nama Barang', 'kunci' => 'nama_varian', 'tipe' => 'teks'],
            ['label' => 'RT/LT/Univ', 'kunci' => 'rt_lt_univ', 'tipe' => 'teks'],
            ['label' => 'Size', 'kunci' => 'size', 'tipe' => 'teks'],
        ];

        foreach (LaporanService::SINGKAT_BULAN as $nama) {
            $kolom[] = ['label' => ucfirst($nama), 'kunci' => $nama, 'tipe' => 'pcs', 'total' => true];
        }

        $kolom[] = ['label' => 'Tanpa Tgl', 'kunci' => 'tanpa_tgl', 'tipe' => 'pcs', 'total' => true];
        $kolom[] = ['label' => 'Total Pcs', 'kunci' => 'total_pcs', 'tipe' => 'pcs', 'total' => true];
        $kolom[] = ['label' => 'Total Nilai', 'kunci' => 'total_nilai', 'tipe' => 'rupiah', 'total' => true];

        return [
            'judul' => 'Barang Terjual per Kode Varian & Size',
            'catatan' => 'Jumlah pcs terjual per bulan, dikelompokkan per kode varian dan size. Kolom "Tanpa Tgl" untuk unit yang tanggal terjualnya belum diisi.',
            'kolom' => $kolom,
            'baris' => $this->service->barangTerjual($f),
        ];
    }

    /**
     * @return array{judul: string, kolom: array<int, array<string, mixed>>, baris: Collection<int, array<string, mixed>>, catatan: ?string}
     */
    private function piutang(FilterLaporan $f): array
    {
        return [
            'judul' => 'Laporan Barang Piutang',
            'catatan' => 'Piutang = unit sudah terjual tetapi transfer ke SMI belum diterima. Nilai memakai harga jual (pricelist). Tidak disaring periode, karena piutang adalah kondisi saat ini.',
            'kolom' => [
                ['label' => 'Nama Marketing', 'kunci' => 'marketing', 'tipe' => 'teks'],
                ['label' => 'Total Pcs', 'kunci' => 'pcs', 'tipe' => 'pcs', 'total' => true],
                ['label' => 'Piutang Regular', 'kunci' => 'piutang_regular', 'tipe' => 'rupiah', 'total' => true],
                ['label' => 'Piutang RS', 'kunci' => 'piutang_rs', 'tipe' => 'rupiah', 'total' => true],
                ['label' => 'Total Nilai Piutang', 'kunci' => 'total_piutang', 'tipe' => 'rupiah', 'total' => true],
                ['label' => 'Piutang Profit SMI', 'kunci' => 'piutang_profit', 'tipe' => 'rupiah', 'total' => true],
            ],
            'baris' => $this->service->piutang($f),
        ];
    }

    /**
     * @return array{judul: string, kolom: array<int, array<string, mixed>>, baris: Collection<int, array<string, mixed>>, catatan: ?string}
     */
    private function matriksMarketing(FilterLaporan $f): array
    {
        $kolom = [
            ['label' => 'Nama Marketing', 'kunci' => 'marketing', 'tipe' => 'teks'],
        ];

        foreach (LaporanService::SINGKAT_BULAN as $b => $nama) {
            $bulan = LaporanService::NAMA_BULAN[$b];
            $kolom[] = ['label' => 'Terjual Reg', 'kunci' => "terjual_{$nama}_regular", 'tipe' => 'pcs', 'total' => true, 'grup' => $bulan];
            $kolom[] = ['label' => 'Terjual RS', 'kunci' => "terjual_{$nama}_rs", 'tipe' => 'pcs', 'total' => true, 'grup' => $bulan];
            $kolom[] = ['label' => 'Tersetor Reg', 'kunci' => "tersetor_{$nama}_regular", 'tipe' => 'pcs', 'total' => true, 'grup' => $bulan];
            $kolom[] = ['label' => 'Tersetor RS', 'kunci' => "tersetor_{$nama}_rs", 'tipe' => 'pcs', 'total' => true, 'grup' => $bulan];
        }

        // Unit yang tanggalnya kosong tetap dihitung, supaya totalnya utuh.
        $kolom[] = ['label' => 'Terjual', 'kunci' => 'terjual_tanpa_tgl', 'tipe' => 'pcs', 'total' => true, 'grup' => 'Tanpa Tgl'];
        $kolom[] = ['label' => 'Tersetor', 'kunci' => 'tersetor_tanpa_tgl', 'tipe' => 'pcs', 'total' => true, 'grup' => 'Tanpa Tgl'];

        return [
            'judul' => 'Laporan Penjualan Marketing — Barang Terjual & Tersetor',
            'catatan' => 'Terjual dihitung dari tanggal terjual; Tersetor dihitung dari tanggal transfer ke SMI. Karena itu satu unit bisa muncul di bulan yang berbeda pada dua kolom tersebut. Kolom "Tanpa Tgl" menampung unit terjual yang tanggalnya belum diisi — di Excel pun ada baris seperti itu, dan uangnya harus tetap terhitung.',
            'kolom' => $kolom,
            'baris' => $this->service->matriksMarketing($f),
        ];
    }

    /**
     * @return array{judul: string, kolom: array<int, array<string, mixed>>, baris: Collection<int, array<string, mixed>>, catatan: ?string}
     */
    private function salesNasional(FilterLaporan $f): array
    {
        return [
            'judul' => 'Sales Bulanan Nasional per Daerah & Tim',
            'catatan' => 'Daerah dan tim diambil dari master marketing. Unit terjual yang marketingnya belum diisi masuk baris "(tanpa daerah)".',
            'kolom' => [
                ['label' => 'Daerah', 'kunci' => 'daerah', 'tipe' => 'teks'],
                ['label' => 'Tim', 'kunci' => 'tim', 'tipe' => 'teks'],
                ['label' => 'Pcs', 'kunci' => 'pcs', 'tipe' => 'pcs', 'total' => true],
                ['label' => 'Total Sales', 'kunci' => 'total', 'tipe' => 'rupiah', 'total' => true],
                ['label' => 'Profit SMI', 'kunci' => 'profit', 'tipe' => 'rupiah', 'total' => true],
            ],
            'baris' => $this->service->salesBulananNasional($f),
        ];
    }

    /**
     * @return array{judul: string, kolom: array<int, array<string, mixed>>, baris: Collection<int, array<string, mixed>>, catatan: ?string}
     */
    private function salesBulanan(FilterLaporan $f): array
    {
        $kolom = [['label' => 'Nama Marketing', 'kunci' => 'marketing', 'tipe' => 'teks']];

        foreach (LaporanService::SINGKAT_BULAN as $b => $nama) {
            $bulan = LaporanService::NAMA_BULAN[$b];
            $kolom[] = ['label' => 'Regular', 'kunci' => "{$nama}_regular", 'tipe' => 'rupiah', 'total' => true, 'grup' => $bulan];
            $kolom[] = ['label' => 'Via RS', 'kunci' => "{$nama}_rs", 'tipe' => 'rupiah', 'total' => true, 'grup' => $bulan];
            $kolom[] = ['label' => 'Total', 'kunci' => "{$nama}_total", 'tipe' => 'rupiah', 'total' => true, 'grup' => $bulan];
        }

        $kolom[] = ['label' => 'Regular', 'kunci' => 'tt_regular', 'tipe' => 'rupiah', 'total' => true, 'grup' => 'Tanpa Tgl'];
        $kolom[] = ['label' => 'Via RS', 'kunci' => 'tt_rs', 'tipe' => 'rupiah', 'total' => true, 'grup' => 'Tanpa Tgl'];
        $kolom[] = ['label' => 'Total', 'kunci' => 'tt_total', 'tipe' => 'rupiah', 'total' => true, 'grup' => 'Tanpa Tgl'];
        $kolom[] = ['label' => 'Total Setahun', 'kunci' => 'total_setahun', 'tipe' => 'rupiah', 'total' => true];
        $kolom[] = ['label' => 'Kontribusi %', 'kunci' => 'kontribusi_persen', 'tipe' => 'persen'];

        return [
            'judul' => 'Sales Marketing Bulan ke Bulan',
            'catatan' => 'Kontribusi % dihitung terhadap total seluruh marketing pada tahun yang dipilih. Kolom "Tanpa Tgl" menampung unit yang tanggal terjualnya belum diisi.',
            'kolom' => $kolom,
            'baris' => $this->service->salesBulananMarketing($f),
        ];
    }

    /**
     * @return array{judul: string, kolom: array<int, array<string, mixed>>, baris: Collection<int, array<string, mixed>>, catatan: ?string}
     */
    private function salesTahunan(FilterLaporan $f): array
    {
        $kolom = [['label' => 'Tahun', 'kunci' => 'tahun', 'tipe' => 'teks']];

        foreach (LaporanService::NAMA_BULAN as $b => $nama) {
            $kolom[] = ['label' => $nama, 'kunci' => LaporanService::SINGKAT_BULAN[$b], 'tipe' => 'rupiah', 'total' => true];
        }

        $kolom[] = ['label' => 'Total Sales', 'kunci' => 'total', 'tipe' => 'rupiah', 'total' => true];
        $kolom[] = ['label' => 'Tanpa Tahun', 'kunci' => 'tanpa_tahun', 'tipe' => 'rupiah', 'total' => true];
        $kolom[] = ['label' => 'Rata-Rata/Bulan', 'kunci' => 'rata_rata', 'tipe' => 'rupiah', 'total' => true];
        $kolom[] = ['label' => 'Naik %', 'kunci' => 'naik_persen', 'tipe' => 'persen'];

        return [
            'judul' => 'Sales Tahunan Nasional',
            'catatan' => 'Kenaikan % dibanding tahun sebelumnya. Tahun tanpa penjualan tampil 0, bukan dikosongkan. Kolom "Tanpa Tahun" untuk unit yang tanggal terjualnya belum diisi.',
            'kolom' => $kolom,
            'baris' => $this->service->salesTahunanNasional($f),
        ];
    }

    /**
     * @return array{judul: string, kolom: array<int, array<string, mixed>>, baris: Collection<int, array<string, mixed>>, catatan: ?string}
     */
    private function adminSales(FilterLaporan $f): array
    {
        return [
            'judul' => 'Admin Laporan Sales Bulanan — Detail per Unit',
            'catatan' => 'Satu baris = satu unit terjual. Kolom Reg- diisi untuk penjualan Regular, kolom RS- untuk penjualan rumah sakit.',
            'kolom' => [
                ['label' => 'Kode GB', 'kunci' => 'kode_gb', 'tipe' => 'teks'],
                ['label' => 'Kode Varian', 'kunci' => 'kode_varian', 'tipe' => 'teks'],
                ['label' => 'Nama Barang', 'kunci' => 'nama_barang', 'tipe' => 'teks'],
                ['label' => 'RT/LT/Univ', 'kunci' => 'rt_lt_univ', 'tipe' => 'teks'],
                ['label' => 'Size', 'kunci' => 'size', 'tipe' => 'teks'],
                ['label' => 'Brand', 'kunci' => 'brand', 'tipe' => 'teks'],
                ['label' => 'Marketing', 'kunci' => 'marketing', 'tipe' => 'teks'],
                ['label' => 'Area', 'kunci' => 'area', 'tipe' => 'teks'],
                ['label' => 'Jalur', 'kunci' => 'via', 'tipe' => 'teks'],
                ['label' => 'Reg Tgl Terjual', 'kunci' => 'reg_tgl_terjual', 'tipe' => 'teks'],
                ['label' => 'Reg Pricelist', 'kunci' => 'reg_price_list', 'tipe' => 'rupiah', 'total' => true],
                ['label' => 'Reg PPN 11%', 'kunci' => 'reg_ppn', 'tipe' => 'rupiah', 'total' => true],
                ['label' => 'Reg Setor SMI', 'kunci' => 'reg_setor', 'tipe' => 'rupiah', 'total' => true],
                ['label' => 'Reg HPP', 'kunci' => 'reg_hpp', 'tipe' => 'rupiah', 'total' => true],
                ['label' => 'Reg Profit', 'kunci' => 'reg_profit', 'tipe' => 'rupiah', 'total' => true],
                ['label' => 'Reg Tim/Leader', 'kunci' => 'reg_tim_leader', 'tipe' => 'rupiah', 'total' => true],
                ['label' => 'Reg Total Transfer', 'kunci' => 'reg_total_transfer', 'tipe' => 'rupiah', 'total' => true],
                ['label' => 'Reg Tgl Setor', 'kunci' => 'reg_tgl_setor', 'tipe' => 'teks'],
                ['label' => 'RS Tgl Terjual', 'kunci' => 'rs_tgl_terjual', 'tipe' => 'teks'],
                ['label' => 'RS Nama PT/RS', 'kunci' => 'rs_customer', 'tipe' => 'teks'],
                ['label' => 'RS No. Invoice', 'kunci' => 'rs_no_invoice', 'tipe' => 'teks'],
                ['label' => 'RS Nilai Invoice', 'kunci' => 'rs_nilai_invoice', 'tipe' => 'rupiah', 'total' => true],
                ['label' => 'RS PPN 11%', 'kunci' => 'rs_ppn', 'tipe' => 'rupiah', 'total' => true],
                ['label' => 'RS Setor SMI', 'kunci' => 'rs_setor', 'tipe' => 'rupiah', 'total' => true],
                ['label' => 'RS HPP', 'kunci' => 'rs_hpp', 'tipe' => 'rupiah', 'total' => true],
                ['label' => 'RS Profit', 'kunci' => 'rs_profit', 'tipe' => 'rupiah', 'total' => true],
                ['label' => 'RS Tim/Leader', 'kunci' => 'rs_tim_leader', 'tipe' => 'rupiah', 'total' => true],
                ['label' => 'RS Total Transfer', 'kunci' => 'rs_total_transfer', 'tipe' => 'rupiah', 'total' => true],
                ['label' => 'RS Tgl Setor', 'kunci' => 'rs_tgl_setor', 'tipe' => 'teks'],
                ['label' => 'Donasi Ke', 'kunci' => 'donasi_ke', 'tipe' => 'teks'],
                ['label' => 'Donasi Dibayar', 'kunci' => 'donasi_dibayar', 'tipe' => 'rupiah', 'total' => true],
                ['label' => 'Status Bayar', 'kunci' => 'status_pembayaran', 'tipe' => 'teks'],
            ],
            'baris' => $this->service->adminSalesBulanan($f),
        ];
    }

    /**
     * @return array{judul: string, kolom: array<int, array<string, mixed>>, baris: Collection<int, array<string, mixed>>, catatan: ?string}
     */
    private function cabangBali(FilterLaporan $f): array
    {
        return [
            'judul' => 'Laporan Cabang Bali (termasuk kolom lokal)',
            'catatan' => 'Baris = unit di gudang Bali menurut data master, ditambah unit yang punya catatan detail admin cabang. Kolom lokal (harga kejual, pasien, user, ekspedisi, fee) hanya terisi untuk unit yang datanya ada di Excel — di contoh klien hanya 1 unit. Yang kosong tampil "-", bukan 0.',
            'kolom' => [
                ['label' => 'Kode GB', 'kunci' => 'kode_gb', 'tipe' => 'teks'],
                ['label' => 'Nama Barang', 'kunci' => 'nama_barang', 'tipe' => 'teks'],
                ['label' => 'RT/LT/Univ', 'kunci' => 'rt_lt_univ', 'tipe' => 'teks'],
                ['label' => 'Size', 'kunci' => 'size', 'tipe' => 'teks'],
                ['label' => 'Status', 'kunci' => 'status_terjual', 'tipe' => 'teks'],
                ['label' => 'Jalur', 'kunci' => 'via', 'tipe' => 'teks'],
                ['label' => 'Marketing', 'kunci' => 'marketing', 'tipe' => 'teks'],
                ['label' => 'Pricelist', 'kunci' => 'price_list', 'tipe' => 'rupiah', 'total' => true],
                ['label' => 'Setor SMI', 'kunci' => 'setor_smi', 'tipe' => 'rupiah', 'total' => true],
                ['label' => 'Total Transfer', 'kunci' => 'total_transfer', 'tipe' => 'rupiah', 'total' => true],
                ['label' => 'Status Bayar', 'kunci' => 'status_pembayaran', 'tipe' => 'teks'],
                ['label' => 'Tgl Transfer', 'kunci' => 'tgl_transfer', 'tipe' => 'teks'],
                ['label' => 'Harga Kejual', 'kunci' => 'harga_kejual', 'tipe' => 'rupiah', 'total' => true],
                ['label' => 'Nama Pasien', 'kunci' => 'nama_pasien', 'tipe' => 'teks'],
                ['label' => 'Nama User', 'kunci' => 'nama_user', 'tipe' => 'teks'],
                ['label' => 'User Fee', 'kunci' => 'user_fee', 'tipe' => 'rupiah', 'total' => true],
                ['label' => 'Ekspedisi', 'kunci' => 'ekspedisi', 'tipe' => 'teks'],
                ['label' => 'Ekspedisi Fee', 'kunci' => 'ekspedisi_fee', 'tipe' => 'rupiah', 'total' => true],
                ['label' => 'Marketing Fee', 'kunci' => 'marketing_fee', 'tipe' => 'rupiah', 'total' => true],
            ],
            'baris' => $this->service->cabangBali($f),
        ];
    }

    /**
     * @return array{judul: string, kolom: array<int, array<string, mixed>>, baris: Collection<int, array<string, mixed>>, catatan: ?string}
     */
    private function marketingTahunan(FilterLaporan $f): array
    {
        $kolom = [
            ['label' => 'Nama Marketing', 'kunci' => 'marketing', 'tipe' => 'teks'],
            ['label' => 'Area', 'kunci' => 'area', 'tipe' => 'teks'],
        ];

        $tahunAkhir = max((int) date('Y'), LaporanService::TAHUN_AWAL);
        for ($t = LaporanService::TAHUN_AWAL; $t <= $tahunAkhir; $t++) {
            $kolom[] = ['label' => (string) $t, 'kunci' => 'th'.$t, 'tipe' => 'rupiah', 'total' => true];
        }

        $kolom[] = ['label' => 'Tanpa Tahun', 'kunci' => 'tanpa_tahun', 'tipe' => 'rupiah', 'total' => true];
        $kolom[] = ['label' => 'Total Sales', 'kunci' => 'total', 'tipe' => 'rupiah', 'total' => true];

        return [
            'judul' => 'Sales Marketing Tahun ke Tahun',
            'catatan' => 'Rentang tahun mengikuti Excel: 2019 sampai tahun berjalan. Tahun tanpa data tampil 0. Kolom "Tanpa Tahun" untuk unit yang tanggal terjualnya belum diisi.',
            'kolom' => $kolom,
            'baris' => $this->service->salesMarketingTahunKeTahun($f),
        ];
    }

    /**
     * @return array{judul: string, kolom: array<int, array<string, mixed>>, baris: Collection<int, array<string, mixed>>, catatan: ?string}
     */
    private function target(FilterLaporan $f): array
    {
        $tahun = $f->tahun ?? (int) date('Y');
        $bulan = $f->bulan !== null ? LaporanService::NAMA_BULAN[$f->bulan] : null;

        return [
            'judul' => 'Target vs Realisasi'.($bulan !== null ? " — {$bulan} {$tahun}" : " — {$tahun}"),
            'catatan' => 'Target belum diisi (di Excel pun kolom target kosong). Selama target kosong, kolom persentase tampil "-", bukan 0%.',
            'kolom' => [
                ['label' => 'Nama Marketing', 'kunci' => 'marketing', 'tipe' => 'teks'],
                ['label' => "Target {$tahun}", 'kunci' => 'target_tahun', 'tipe' => 'rupiah', 'total' => true],
                ['label' => 'Realisasi', 'kunci' => 'realisasi_tahun', 'tipe' => 'rupiah', 'total' => true],
                ['label' => 'Tahun %', 'kunci' => 'tahun_persen', 'tipe' => 'persen'],
                ['label' => 'Kurang', 'kunci' => 'kurang', 'tipe' => 'rupiah', 'total' => true],
                ['label' => 'Target Bulan', 'kunci' => 'target_bulan', 'tipe' => 'rupiah', 'total' => true],
                ['label' => 'Bulan %', 'kunci' => 'bulan_persen', 'tipe' => 'persen'],
            ],
            'baris' => $this->service->targetVsRealisasi($f),
        ];
    }
}
