<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Counter nomor pengambilan buffer: K<urut>.<bulan>.<tahun>.
 *
 * Sebelumnya nomor dokumen diturunkan dari `id` (BR-00001) — pola itu tidak bisa
 * memberi "angka di depan yang terus bertambah, reset hanya saat ganti tahun",
 * karena `id` tidak pernah kembali ke 1.
 *
 * Karena itu butuh counter sendiri, dan ia HARUS bisa dikunci (lockForUpdate):
 * nomor ini dipesan sebelum dokumen disimpan, jadi dua penyimpanan bersamaan
 * yang tidak dikunci akan mendapat nomor yang sama.
 *
 * Barisnya menyimpan `tahun` yang sedang berjalan, supaya reset tahunan cukup
 * membandingkan angka, bukan menebak dari tanggal dokumen terakhir.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('buffer_request_sequences', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('tahun');
            $table->unsignedBigInteger('last_number')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('buffer_request_sequences');
    }
};
