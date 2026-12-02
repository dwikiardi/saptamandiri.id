<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kode varian berperan sebagai "Kode_Unik" produk (lihat flowchart SMI:
 * TABLE_GUDANG.Kode_Unik sebagai Unique Key).
 *
 * Sebelumnya kolom ini hanya punya index biasa (MUL), sehingga duplikat bisa
 * lolos — terbukti pada kode MWKFS03 yang dipakai dua varian D1 Walker
 * (11 inch dan 17 inch). Migration ini menegakkan keunikan di level database.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('barang_varians', function (Blueprint $table) {
            $table->dropIndex('barang_varians_kode_varian_index');
            $table->unique('kode_varian', 'barang_varians_kode_varian_unique');
        });
    }

    public function down(): void
    {
        Schema::table('barang_varians', function (Blueprint $table) {
            $table->dropUnique('barang_varians_kode_varian_unique');
            $table->index('kode_varian', 'barang_varians_kode_varian_index');
        });
    }
};
