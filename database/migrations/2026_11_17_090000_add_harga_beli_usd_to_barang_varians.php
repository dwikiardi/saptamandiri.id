<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Harga beli ke pabrik dalam USD per pcs — kolom "harga beli ke pabrik ($)"
 * di sheet Gudang Buffer Stock.
 *
 * Kenapa kolom tersendiri, bukan harga_pokok ÷ kurs: di Excel kedua angka itu
 * memang DUA data berbeda, bukan satu angka yang dikonversi. Rasio
 * harga_pokok ÷ usd di data yang ada berkisar 12.000–43.000, jadi tidak ada
 * kurs tunggal yang bisa menurunkannya. Menghitung USD dari Rupiah akan
 * menampilkan angka karangan.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('barang_varians', 'harga_beli_usd')) {
            return;
        }

        Schema::table('barang_varians', function (Blueprint $table): void {
            $table->decimal('harga_beli_usd', 12, 2)->nullable()->after('harga_pokok');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('barang_varians', 'harga_beli_usd')) {
            return;
        }

        Schema::table('barang_varians', function (Blueprint $table): void {
            $table->dropColumn('harga_beli_usd');
        });
    }
};
