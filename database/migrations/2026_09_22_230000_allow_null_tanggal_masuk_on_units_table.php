<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tanggal boleh kosong untuk data warisan Excel.
 *
 * Sheet `laporan stock gudang & admin` hanya mengisi Tanggal Masuk pada 2 dari
 * 13 baris, dan 2 baris bahkan tidak punya Tgl Dikirim sama sekali. Mengarang
 * tanggal hanya supaya kolom NOT NULL terpenuhi akan membuat laporan stok dan
 * laporan periode salah tanpa jejak — jadi lebih baik dibiarkan kosong.
 *
 * Input BARU tetap wajib: kewajiban itu ditegakkan di form (UnitForm), bukan di
 * skema database, supaya data lama masih bisa disimpan.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('units', function (Blueprint $table): void {
            $table->date('tanggal_masuk')->nullable()->change();
        });

        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->date('tanggal')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('stock_movements', function (Blueprint $table): void {
            $table->date('tanggal')->nullable(false)->change();
        });

        Schema::table('units', function (Blueprint $table): void {
            $table->date('tanggal_masuk')->nullable(false)->change();
        });
    }
};
