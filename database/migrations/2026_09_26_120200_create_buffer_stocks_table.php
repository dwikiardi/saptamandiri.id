<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Stok Buffer — qty per produk+varian (Plan §2, "buffer stock").
 *
 * Kenapa tabel qty terpisah, bukan sekadar gudang bertipe `buffer` di `units`:
 *
 * Di Excel, buffer stock dicatat sebagai ANGKA per ukuran ("d1 walker short 156"),
 * bukan 156 baris unit dengan Kode GB masing-masing. Kalau dipaksa jadi baris
 * `units`, sistem harus mengarang 156 Kode GB untuk barang yang belum tentu
 * pernah masuk siap edar — dan nomor itu jadi sampah saat dihapus.
 *
 * Jadi pembagiannya tegas:
 * - `buffer_stocks`  = angka stok (belum punya identitas fisik)
 * - `units`          = unit fisik berkode GB, dibuat SAAT diambil dari buffer
 *                      (itulah momen barang benar-benar "jalan")
 *
 * `qty` di sini adalah kolom yang dibaca layar; ia HANYA berubah lewat
 * App\Support\PengambilanBuffer, selalu di dalam transaksi + lockForUpdate,
 * dan setiap perubahannya meninggalkan baris di `buffer_stock_movements`.
 * Tidak ada jalur tulis lain — kalau angka di sini bisa diubah dari mana saja,
 * audit stok jadi tidak bisa dipercaya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('buffer_stocks', function (Blueprint $table) {
            $table->id();

            $table->foreignId('gudang_id')->constrained('gudangs')->cascadeOnDelete();
            $table->foreignId('barang_id')->constrained('barangs')->restrictOnDelete();
            $table->foreignId('barang_varian_id')->constrained('barang_varians')->restrictOnDelete();

            $table->integer('qty')->default(0);

            $table->timestamps();

            // Satu baris per varian per gudang. Nama index ditulis eksplisit
            // supaya tidak kena batas 64 karakter MySQL saat auto-generate.
            $table->unique(['gudang_id', 'barang_varian_id'], 'buffer_stocks_gudang_varian_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('buffer_stocks');
    }
};
