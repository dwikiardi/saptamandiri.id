<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Isi `barang_varians.harga_beli_usd` dari sheet "Gudang Buffer Stock"
 * (kolom "harga beli ke pabrik ($)"). Idempoten: varian yang kolomnya sudah
 * diisi manual tidak ditimpa, hanya yang masih NULL yang diisi.
 *
 * Data: 47 baris kode varian (MWKFS03 punya dua baris di Excel — 11 inch
 * $31,85 dan 17 inch $34,45 — di aplikasi dua kode varian berbeda).
 */
return new class extends Migration
{
    public function up(): void
    {
        $usd = [
            'MAF0002' => 7, 'MCOAJ02' => 19.2, 'MCT0001' => 52.25,
            'MKNOA03' => 63.85, 'MKNPO08' => 63.85, 'MKNOA07' => 25.4,
            'MWATL01' => 20.25, 'MANDI01' => 12.1,
            'MWKFS03-11' => 31.85, 'MWKFS03-17' => 34.45,
            'MEL0050' => 1.95, 'MHPPO02' => 65.15, 'MCO0001' => 2.95,
            'MWAPL03' => 58.35, 'MSI0007' => 8.35, 'MSI0002' => 3.8,
            'MCH0004' => 50.95, 'MKNOA06' => 41.25, 'MSH0061' => 8.6,
            'MKNPO05' => 32.85, 'MELPO04' => 37.9, 'MNS0001' => 12.15,
            'MANQF01' => 15, 'MWRQF01' => 13.2, 'MWRQF02' => 13.95,
            'MWAQF01' => 24, 'MWAQF02' => 39.75, 'MWKUN90' => 24.3,
            'MELPO02' => 24.25, 'MARAB01' => 20.5, 'MAN0061' => 4.75,
            'MARFM07' => 8.55, 'MWRF02' => 6.65, 'MWRF01' => 4.4,
            'MKNNP74' => 13.95,
            'KB-SZ-B11' => 14, 'KB-SZ-B12' => 12, 'KB-JZ-F2' => 8,
            'KB-XZ-A18' => 46, 'KB-XZ-A29' => 17.5, 'KB-XZ-C16' => 15,
            'KB-XZ-B10' => 11, 'KB-XZ-C17' => 7.7, 'KB-SZ-B3' => 50,
            'KB-XZ-D1' => 9.5, 'KB-XZ-D2' => 11.5,
        ];

        foreach ($usd as $kode => $harga) {
            \Illuminate\Support\Facades\DB::table('barang_varians')
                ->where('kode_varian', $kode)
                ->whereNull('harga_beli_usd')
                ->update(['harga_beli_usd' => $harga]);
        }
    }

    public function down(): void
    {
        // Data master: biarkan. Kolomnya di-drop migrasi di atasnya.
    }
};
