<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dua kolom yang dibutuhkan agar layar buffer mengikuti sheet Excel:
 *
 * 1. `buffer_stock_movements.no_dokumen` — "Nomor Penginputan barang" (M…).
 *    Satu form barang masuk berisi banyak baris barang, tetapi Excel hanya
 *    mencetak SATU nomor untuk seluruh form. Karena jejaknya disimpan per baris
 *    (satu movement per varian), nomor itu distempel ke semua baris form yang
 *    sama. Tanpa kolom ini, nomor penginputan tidak punya tempat tinggal dan
 *    modal barang masuk tidak bisa menampilkannya di riwayat.
 *
 * 2. Ambang Status Stock (`stock_tipis`/`stock_warning`/`stock_aman`) di varian.
 *    Di Excel ketiganya adalah ANGKA PER BARANG-UKURAN (contoh AFO Leaf Spring
 *    RT S: 7 / 10 / 15), bukan satu angka global — jadi tempatnya memang di
 *    varian. Angka inilah yang mewarnai kolom Status Stock: sisa ≤ tipis =
 *    merah, ≤ warning = kuning, selebihnya aman.
 *
 * Default 0 (bukan null) supaya aturannya selalu terdefinisi: stok nol masuk
 * "tipis", stok berisi dianggap aman sampai admin mengisi ambangnya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('buffer_stock_movements', function (Blueprint $table) {
            $table->string('no_dokumen')->nullable()->after('no_po_pabrik');
        });

        Schema::table('barang_varians', function (Blueprint $table) {
            $table->unsignedInteger('stock_tipis')->default(0)->after('profit_smi');
            $table->unsignedInteger('stock_warning')->default(0)->after('stock_tipis');
            $table->unsignedInteger('stock_aman')->default(0)->after('stock_warning');
        });
    }

    public function down(): void
    {
        Schema::table('buffer_stock_movements', function (Blueprint $table) {
            $table->dropColumn('no_dokumen');
        });

        Schema::table('barang_varians', function (Blueprint $table) {
            $table->dropColumn(['stock_tipis', 'stock_warning', 'stock_aman']);
        });
    }
};
