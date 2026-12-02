<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Target penjualan (Plan §4, sheet `Sales minggu-bulan-tahun`).
 *
 * Di Excel, kolom "target tahun 2026" dan "Target perbulan 2026" ada tapi
 * SELURUH nilainya kosong. Tabel ini disiapkan supaya laporan target vs
 * realisasi bisa jalan begitu klien mengisi angkanya — dan laporan wajib
 * menampilkan "-" selama target belum ada, bukan 0% (0% berarti gagal total).
 *
 * `bulan` null = target setahun penuh.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('targets', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('marketing_id')->nullable()->constrained('marketings')->cascadeOnDelete();
            $table->unsignedSmallInteger('tahun');
            $table->unsignedTinyInteger('bulan')->nullable();
            $table->decimal('nilai', 15, 2)->default(0);
            $table->timestamps();

            $table->unique(['marketing_id', 'tahun', 'bulan']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('targets');
    }
};
