<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Unit lama bisa tertinggal di blm_diproses / blm_transfer padahal blok admin
 * (PPN, invoice, total transfer) sudah lengkap — akibat jalur lama yang menulis
 * angka admin tanpa menaikkan status. Selaraskan sekali di sini.
 *
 * Yang datanya memang belum lengkap dibiarkan: kosongnya berarti admin belum isi.
 */
return new class extends Migration
{
    public function up(): void
    {
        $lengkap = [
            "via = 'regular' and nilai_ppn_11_reg is not null and total_ditransfer_reg is not null",
            "via = 'rs' and no_invoice is not null and nilai_ppn_11_rs is not null and total_ditransfer_rs is not null",
            "via = 'donasi' and ke_dokter_siapa is not null and harga_yang_dibayar is not null",
        ];

        foreach ($lengkap as $syarat) {
            DB::table('units')
                ->whereIn('status_pembayaran', ['blm_diproses', 'blm_transfer'])
                ->whereRaw($syarat)
                ->whereRaw("via <> 'donasi'")
                ->update(['status_pembayaran' => 'menunggu_setoran']);

            DB::table('units')
                ->whereIn('status_pembayaran', ['blm_diproses', 'blm_transfer'])
                ->whereRaw($syarat)
                ->whereRaw("via = 'donasi'")
                ->update(['status_pembayaran' => 'sudah_transfer']);
        }
    }

    public function down(): void
    {
        // Tidak dikembalikan: status lama tidak bisa dibedakan setelah diselaraskan.
    }
};
