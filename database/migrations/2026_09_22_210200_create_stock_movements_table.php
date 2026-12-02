<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jejak audit perpindahan unit (Plan §2).
 *
 * Diisi OTOMATIS oleh sistem (masuk saat unit dicatat, terjual saat ditandai
 * terjual). Belum ada form manual di F2.
 *
 * Catatan untuk nanti: klien menyebut `buffer stock` sebagai "tempat naruh
 * barang transit lalu jalan lagi" — jadi buffer bukan tipe gudang, melainkan
 * salah satu jenis perpindahan di tabel ini (`tipe` = pindah). Karena itu
 * tabelnya sudah siap menampung konsep itu tanpa migrasi ulang.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('unit_id')->constrained('units')->cascadeOnDelete();
            $table->string('tipe');
            $table->foreignId('gudang_asal_id')->nullable()->constrained('gudangs')->nullOnDelete();
            $table->foreignId('gudang_tujuan_id')->nullable()->constrained('gudangs')->nullOnDelete();
            $table->date('tanggal');
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('catatan')->nullable();
            $table->timestamps();

            $table->index(['unit_id', 'tanggal']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};
