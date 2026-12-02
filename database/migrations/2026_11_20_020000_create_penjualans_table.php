<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Dokumen penjualan (TRJ-xxxx) — hasil satu kali "Tandai Terjual".
 *
 * SATU dokumen = SATU kali tandai terjual = kode unik baru, sama seperti
 * setoran (ST-xxxxx) satu dokumen per satu transfer. Lebar GB-nya dibuka di
 * halaman detail, mengikuti sheet "Setoran" (Blok Kiri: Kode Unik, Nama
 * Barang, RT/LT/Univ, Size, Lot Number, Status Barang Terjual via).
 *
 * Angka uang (setor SMI / PPN / tim) TIDAK disimpan di sini: nilainya baru
 * terisi saat admin melengkapi (tahap 3), dan diturunkan dari unitnya supaya
 * tidak ada dua sumber kebenaran yang bisa menyimpang.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('penjualans', function (Blueprint $table) {
            $table->id();
            $table->string('no')->nullable()->unique();
            $table->foreignId('marketing_id')->nullable()->constrained('marketings')->nullOnDelete();
            $table->date('tgl_terjual')->nullable();
            $table->unsignedInteger('jumlah_gb')->default(0);
            $table->text('catatan')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index('marketing_id');
        });

        Schema::table('units', function (Blueprint $table) {
            $table->foreignId('penjualan_id')->nullable()->after('gudang_id')
                ->constrained('penjualans')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('units', function (Blueprint $table) {
            $table->dropConstrainedForeignId('penjualan_id');
        });

        Schema::dropIfExists('penjualans');
    }
};
