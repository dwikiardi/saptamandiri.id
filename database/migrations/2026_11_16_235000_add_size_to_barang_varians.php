<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kolom `size` (ukuran fisik varian: S, M, XS, All Size, dst) sudah ada di
 * database produksi tetapi belum pernah punya migrasi — akibatnya skema
 * in-memory pada tes tidak mengenalnya. Idempoten supaya aman dijalankan di
 * produksi yang kolomnya sudah ada.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('barang_varians', 'size')) {
            return;
        }

        Schema::table('barang_varians', function (Blueprint $table): void {
            $table->string('size')->nullable()->after('nama_varian');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('barang_varians', 'size')) {
            return;
        }

        Schema::table('barang_varians', function (Blueprint $table): void {
            $table->dropColumn('size');
        });
    }
};
