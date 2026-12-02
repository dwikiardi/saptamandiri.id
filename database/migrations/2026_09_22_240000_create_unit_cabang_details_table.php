<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Kolom lokal cabang Bali (Plan §4, sheet `gudang bali,awan`).
 *
 * Sheet itu punya 7 kolom yang TIDAK ada di ledger pusat: harga kejual, nama
 * pasien, nama user + fee-nya, ekspedisi + fee-nya, dan marketing fee. Karena
 * hanya berlaku untuk cabang, kolomnya dipisah ke tabel sendiri — bukan
 * ditambahkan ke `units` yang dipakai semua gudang.
 *
 * Satu unit maksimal punya satu baris detail cabang.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('unit_cabang_details', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('unit_id')->unique()->constrained('units')->cascadeOnDelete();

            $table->decimal('harga_kejual', 15, 2)->nullable();
            $table->string('nama_pasien')->nullable();
            $table->string('nama_user')->nullable();
            $table->decimal('user_fee', 15, 2)->nullable();
            $table->string('ekspedisi')->nullable();
            $table->decimal('ekspedisi_fee', 15, 2)->nullable();
            $table->decimal('marketing_fee', 15, 2)->nullable();

            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('unit_cabang_details');
    }
};
