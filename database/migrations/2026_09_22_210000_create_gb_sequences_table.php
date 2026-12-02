<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Penomoran Kode GB (Plan §1.4).
 *
 * Kode unik unit fisik digenerate sistem, bukan diketik user. Dipisah ke tabel
 * sendiri (bukan Setting) karena Setting di-cache — nilai yang di-cache tidak
 * bisa dikunci dengan lockForUpdate, sehingga dua input bersamaan berpotensi
 * mendapat nomor yang sama.
 *
 * Tabel ini sengaja hanya berisi SATU baris (id = 1). Setiap pengambilan nomor
 * mengunci baris tersebut di dalam transaksi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('gb_sequences', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('last_number')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('gb_sequences');
    }
};
