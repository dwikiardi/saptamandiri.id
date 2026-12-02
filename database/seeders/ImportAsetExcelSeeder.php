<?php

namespace Database\Seeders;

use App\Enums\StatusPembayaran;
use App\Enums\StatusUnit;
use App\Enums\TipeMutasi;
use App\Enums\ViaPenjualan;
use App\Models\BarangVarian;
use App\Models\Customer;
use App\Models\Gudang;
use App\Models\Marketing;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Auth;

/**
 * Impor 13 unit dari Excel klien: sheet `laporan stock gudang & admin`.
 *
 * Sumber: source/contoh-format-web-smi.xlsx baris 7–24.
 *
 * CIRI KHUSUS impor ini — Kode GB dipakai APA ADANYA (GB-1234, GB-124, GB-986,
 * GB-2096, GB-3206…GB-3219). Angka itu berasal dari luar sistem, jadi tidak
 * berurutan. Unit::booted() hanya men-generate Kode GB bila kolomnya kosong,
 * sehingga mengisi kolom ini sebelum simpan sudah cukup — tidak ada jalur
 * khusus dan generator tetap utuh untuk input baru.
 *
 * Idempotent: `updateOrCreate` by `kode_gb`, jadi aman dijalankan berulang.
 * Balikkan dengan: php artisan aset:import-excel --undo
 */
class ImportAsetExcelSeeder extends Seeder
{
    /**
     * Kolom uang TIDAK ditulis di sini.
     *
     * `price_list`, `setor_smi`, `harga_pokok`, `profit_smi` diambil Unit::saving()
     * dari varian yang dipilih — sudah dicocokkan satu per satu dengan Excel
     * (7 varian, 0 selisih). Menuliskannya manual justru berisiko menyimpang
     * dari master. Blok Regular/RS juga dihitung ulang oleh hitungBlok().
     *
     * @var array<int, array<string, mixed>>
     */
    private const BARIS = [
        [
            'kode_gb' => 'GB-1234',
            'kode_varian' => 'MWKFS03-11',
            'tanggal_masuk' => '2026-08-15',
            'rt_lt_univ' => 'Univ', 'size' => 'M', 'lot_number' => '2025-05',
            'gudang' => 'HO,supri', 'tgl_dikirim' => null,
            'status_excel' => 'terjual', 'tgl_terjual' => '2026-01-01',
            'via' => 'Regular', 'marketing' => 'arman',
            'customer' => null, 'no_invoice' => null,
            // Kolom RS di baris ini berisi angka sisa di Excel (unit-nya Regular),
            // jadi sengaja tidak diisi — blok RS tidak relevan untuk jalur Regular.
            'ppn_rs_manual' => false, 'nilai_ppn_11_rs' => null,
            'dengan_tim_leader' => false,
            'status_pembayaran' => 'sudah_transfer', 'tgl_transfer' => '2026-01-01',
        ],
        [
            'kode_gb' => 'GB-124',
            'kode_varian' => 'MWKFS03-11',
            'tanggal_masuk' => '2026-01-01',
            'rt_lt_univ' => 'Univ', 'size' => 'M', 'lot_number' => '2025-06',
            'gudang' => 'jogja,taryam', 'tgl_dikirim' => '2026-02-01',
            'status_excel' => 'terjual', 'tgl_terjual' => '2026-04-02',
            'via' => 'RS', 'marketing' => 'awan',
            'customer' => 'Agora General Hospital - Siloam Hospital Agora',
            'no_invoice' => null,
            // Excel mengisi kolom "Nilai PPn 11% RS" = 450.000 tanpa No.Invoice
            // dan tanpa Nilai Invoice. Tanpa flag manual ini, hitungBlokRs()
            // akan menimpanya menjadi 0 (karena nilai_invoice kosong) dan angka
            // Excel hilang. Ini persis alasan fitur dua-mode PPN dibuat.
            'ppn_rs_manual' => true, 'nilai_ppn_11_rs' => 450000,
            'dengan_tim_leader' => true,
            'status_pembayaran' => 'sudah_transfer', 'tgl_transfer' => null,
        ],
        [
            'kode_gb' => 'GB-986',
            'kode_varian' => 'KB-XZ-C16',
            'tanggal_masuk' => null,
            'rt_lt_univ' => 'RT', 'size' => null, 'lot_number' => '2025-07',
            'gudang' => 'jogja,taryam', 'tgl_dikirim' => '2026-03-01',
            'status_excel' => 'terjual', 'tgl_terjual' => '2026-04-03',
            'via' => 'Regular', 'marketing' => 'deni',
            'customer' => null, 'no_invoice' => null,
            'ppn_rs_manual' => false, 'nilai_ppn_11_rs' => null,
            'dengan_tim_leader' => false,
            'status_pembayaran' => 'blm_transfer', 'tgl_transfer' => null,
        ],
        [
            'kode_gb' => 'GB-2096',
            'kode_varian' => 'MWATL01',
            'tanggal_masuk' => null,
            'rt_lt_univ' => 'Univ', 'size' => 'M', 'lot_number' => '2025-08',
            'gudang' => 'jogja,taryam', 'tgl_dikirim' => '2026-05-01',
            'status_excel' => 'terjual', 'tgl_terjual' => '2026-04-04',
            'via' => 'Regular', 'marketing' => 'angga',
            'customer' => null, 'no_invoice' => null,
            'ppn_rs_manual' => false, 'nilai_ppn_11_rs' => null,
            'dengan_tim_leader' => true,
            'status_pembayaran' => 'blm_transfer', 'tgl_transfer' => null,
        ],
        [
            'kode_gb' => 'GB-3206',
            'kode_varian' => 'MEL0050',
            'tanggal_masuk' => null,
            'rt_lt_univ' => 'Univ', 'size' => null, 'lot_number' => '2025-09',
            'gudang' => 'surabaya,angga', 'tgl_dikirim' => '2026-04-01',
            'status_excel' => 'blm terjual', 'tgl_terjual' => null,
            'via' => null, 'marketing' => null,
            'customer' => null, 'no_invoice' => null,
            'ppn_rs_manual' => false, 'nilai_ppn_11_rs' => null,
            'dengan_tim_leader' => false,
            'status_pembayaran' => null, 'tgl_transfer' => null,
        ],
        [
            'kode_gb' => 'GB-3207',
            'kode_varian' => 'MKNOA07',
            'tanggal_masuk' => null,
            'rt_lt_univ' => 'Univ', 'size' => null, 'lot_number' => '2025-10',
            'gudang' => 'surabaya,angga', 'tgl_dikirim' => '2026-01-01',
            'status_excel' => 'blm terjual', 'tgl_terjual' => null,
            'via' => null, 'marketing' => null,
            'customer' => null, 'no_invoice' => null,
            'ppn_rs_manual' => false, 'nilai_ppn_11_rs' => null,
            'dengan_tim_leader' => true,
            'status_pembayaran' => null, 'tgl_transfer' => null,
        ],
        [
            'kode_gb' => 'GB-3209',
            'kode_varian' => 'MKNOA07',
            'tanggal_masuk' => null,
            'rt_lt_univ' => 'Univ', 'size' => null, 'lot_number' => '2025-12',
            'gudang' => 'jogja,taryam', 'tgl_dikirim' => '2026-07-01',
            'status_excel' => 'blm terjual', 'tgl_terjual' => null,
            'via' => null, 'marketing' => null,
            'customer' => null, 'no_invoice' => null,
            'ppn_rs_manual' => false, 'nilai_ppn_11_rs' => null,
            'dengan_tim_leader' => false,
            'status_pembayaran' => null, 'tgl_transfer' => null,
        ],
        [
            'kode_gb' => 'GB-3211',
            'kode_varian' => 'MANDI01',
            'tanggal_masuk' => null,
            'rt_lt_univ' => 'Univ', 'size' => null, 'lot_number' => '2025-14',
            'gudang' => 'bali,awan', 'tgl_dikirim' => '2026-08-01',
            'status_excel' => 'blm terjual', 'tgl_terjual' => null,
            'via' => null, 'marketing' => null,
            'customer' => null, 'no_invoice' => null,
            'ppn_rs_manual' => false, 'nilai_ppn_11_rs' => null,
            'dengan_tim_leader' => false,
            'status_pembayaran' => null, 'tgl_transfer' => null,
        ],
        [
            'kode_gb' => 'GB-3212',
            'kode_varian' => 'MWATL01',
            'tanggal_masuk' => null,
            'rt_lt_univ' => 'Univ', 'size' => 'S', 'lot_number' => '2025-15',
            'gudang' => 'karawang,ujang', 'tgl_dikirim' => '2026-09-01',
            'status_excel' => 'terjual', 'tgl_terjual' => '2026-01-01',
            'via' => 'RS', 'marketing' => null,
            'customer' => null, 'no_invoice' => null,
            'ppn_rs_manual' => false, 'nilai_ppn_11_rs' => null,
            'dengan_tim_leader' => false,
            'status_pembayaran' => 'blm_transfer', 'tgl_transfer' => null,
        ],
        [
            'kode_gb' => 'GB-3213',
            'kode_varian' => 'MWATL01',
            'tanggal_masuk' => null,
            'rt_lt_univ' => 'Univ', 'size' => 'S', 'lot_number' => '2025-16',
            'gudang' => 'jogja,taryam', 'tgl_dikirim' => '2026-01-01',
            'status_excel' => 'terjual', 'tgl_terjual' => '2026-01-01',
            'via' => 'Regular', 'marketing' => 'taryam',
            'customer' => null, 'no_invoice' => null,
            'ppn_rs_manual' => false, 'nilai_ppn_11_rs' => null,
            'dengan_tim_leader' => false,
            'status_pembayaran' => 'sudah_transfer', 'tgl_transfer' => '2026-02-02',
        ],
        [
            'kode_gb' => 'GB-3215',
            'kode_varian' => 'MANDI01',
            'tanggal_masuk' => null,
            'rt_lt_univ' => 'Univ', 'size' => 'All Size', 'lot_number' => '2025-18',
            'gudang' => 'jogja,taryam', 'tgl_dikirim' => '2026-11-01',
            'status_excel' => 'terjual', 'tgl_terjual' => '2026-02-02',
            'via' => 'RS', 'marketing' => null,
            'customer' => null, 'no_invoice' => null,
            'ppn_rs_manual' => false, 'nilai_ppn_11_rs' => null,
            'dengan_tim_leader' => false,
            'status_pembayaran' => 'blm_transfer', 'tgl_transfer' => null,
        ],
        [
            'kode_gb' => 'GB-3217',
            'kode_varian' => 'KB-XZ-C17',
            'tanggal_masuk' => null,
            'rt_lt_univ' => 'Univ', 'size' => null, 'lot_number' => '2025-20',
            'gudang' => 'karawang,ujang', 'tgl_dikirim' => null,
            'status_excel' => 'blm terjual', 'tgl_terjual' => null,
            'via' => null, 'marketing' => null,
            'customer' => null, 'no_invoice' => null,
            'ppn_rs_manual' => false, 'nilai_ppn_11_rs' => null,
            'dengan_tim_leader' => false,
            'status_pembayaran' => null, 'tgl_transfer' => null,
        ],
        [
            'kode_gb' => 'GB-3219',
            'kode_varian' => 'MKNPO08',
            'tanggal_masuk' => null,
            'rt_lt_univ' => 'Univ', 'size' => null, 'lot_number' => '2025-22',
            'gudang' => 'karawang,ujang', 'tgl_dikirim' => null,
            'status_excel' => 'terjual', 'tgl_terjual' => null,
            'via' => 'RS', 'marketing' => 'angga',
            'customer' => null, 'no_invoice' => null,
            'ppn_rs_manual' => false, 'nilai_ppn_11_rs' => null,
            'dengan_tim_leader' => false,
            'status_pembayaran' => 'blm_transfer', 'tgl_transfer' => null,
        ],
    ];

    public const CATATAN = 'Impor Excel: laporan stock gudang & admin (Kode GB asli)';

    public function run(): void
    {
        $user = User::query()->orderBy('id')->first();

        if ($user !== null) {
            Auth::login($user);
        }

        $gudangs = Gudang::query()->pluck('id', 'nama');
        $marketings = Marketing::query()->pluck('id', 'nama');
        $customers = Customer::query()->pluck('id', 'nama');
        $varian = BarangVarian::query()->get()->keyBy('kode_varian');

        $dibuat = 0;
        $diperbarui = 0;
        $masalah = [];

        foreach (self::BARIS as $baris) {
            $v = $varian->get($baris['kode_varian']);

            if ($v === null) {
                $masalah[] = "{$baris['kode_gb']}: varian {$baris['kode_varian']} tidak ada di master";

                continue;
            }

            $namaGudang = explode(',', (string) $baris['gudang'])[0];
            $gudangId = $gudangs->get($namaGudang);

            if ($gudangId === null) {
                $masalah[] = "{$baris['kode_gb']}: gudang {$namaGudang} tidak ada di master";

                continue;
            }

            $marketingId = $baris['marketing'] !== null
                ? $marketings->get($baris['marketing'])
                : null;

            $customerId = $baris['customer'] !== null
                ? $customers->get($baris['customer'])
                : null;

            $terjual = $baris['status_excel'] === 'terjual';

            $unit = Unit::withTrashed()->updateOrCreate(
                ['kode_gb' => $baris['kode_gb']],
                [
                    'barang_id' => $v->barang_id,
                    'barang_varian_id' => $v->id,
                    'gudang_id' => $gudangId,
                    'tanggal_masuk' => $baris['tanggal_masuk'],
                    'rt_lt_univ' => $baris['rt_lt_univ'],
                    'size' => $baris['size'],
                    'lot_number' => $baris['lot_number'],
                    'lokasi_detail' => $baris['gudang'],
                    'tgl_dikirim' => $baris['tgl_dikirim'],
                    'tgl_terjual' => $baris['tgl_terjual'],
                    'via' => $baris['via'] !== null
                        ? ViaPenjualan::from(strtolower($baris['via']))
                        : null,
                    'marketing_id' => $marketingId,
                    'tim' => $marketingId !== null
                        ? Marketing::query()->find($marketingId)?->tim
                        : null,
                    'customer_id' => $customerId,
                    'no_invoice' => $baris['no_invoice'],
                    'ppn_rs_manual' => $baris['ppn_rs_manual'],
                    'nilai_ppn_11_rs' => $baris['nilai_ppn_11_rs'],
                    'dengan_tim_leader' => $baris['dengan_tim_leader'],
                    'status_pembayaran' => $baris['status_pembayaran'] !== null
                        ? StatusPembayaran::from($baris['status_pembayaran'])
                        : null,
                    'tgl_transfer_ke_smi' => $baris['tgl_transfer'],
                    'catatan' => self::CATATAN,
                    'user_id' => $user?->id,
                    'deleted_at' => null,
                ]
            );

            // Status diturunkan dari aturan aplikasi, bukan disalin dari Excel.
            // Excel hanya kenal "terjual / blm terjual"; sedangkan aplikasi
            // memisahkan "sudah lengkap" (Completed) dari "perlu tindakan admin"
            // (MenungguAdmin). Unit yang kolom admin-nya belum lengkap di Excel
            // otomatis masuk antrean halaman "Menunggu Proses Admin" — itulah
            // gunanya halaman itu.
            $unit->status = ! $terjual
                ? StatusUnit::Ready
                : ($unit->blokAdminLengkap() ? StatusUnit::Completed : StatusUnit::MenungguAdmin);

            $unit->save();

            $unit->wasRecentlyCreated ? $dibuat++ : $diperbarui++;

            if (! $unit->mutasi()->exists()) {
                $unit->mutasi()->create([
                    'tipe' => TipeMutasi::Masuk,
                    'gudang_tujuan_id' => $unit->gudang_id,
                    'tanggal' => $unit->tanggal_masuk,
                    'user_id' => $user?->id,
                    'catatan' => 'Barang masuk (impor Excel) — gudang '.$namaGudang,
                ]);
            }
        }

        $this->command?->info("Impor aset Excel: {$dibuat} dibuat, {$diperbarui} diperbarui.");

        foreach ($masalah as $m) {
            $this->command?->warn("  ! {$m}");
        }
    }
}
