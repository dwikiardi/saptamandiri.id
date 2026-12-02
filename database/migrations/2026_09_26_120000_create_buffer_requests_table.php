<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Form Pengambilan Buffer Stock — dokumennya (Plan §2).
 *
 * Satu baris = satu dokumen pengambilan. Rinciannya ada di
 * `buffer_request_items` (satu baris per produk+varian).
 *
 * Kolom `no` sengaja NULLABLE meski unik: nomor dokumen diturunkan dari `id`
 * (BR-00001) di dalam model setelah insert. Memakai `id` sebagai urutan berarti
 * tidak butuh tabel counter terpisah dan tidak mungkin bentrok — berbeda dengan
 * Kode GB yang harus dipesan SEBELUM unit lahir, sehingga butuh lock sendiri.
 *
 * Dua centang di sini menyalin form Excel klien: satu item bisa diminta masuk
 * ke laporan gudang buffer (barang keluar) dan/atau laporan gudang siap edar
 * (barang masuk). Dua-duanya dipertahankan supaya hasil cetak sama dengan
 * kebiasaan admin, bukan memaksa satu bentuk baru.
 *
 * Soft delete: dokumen yang salah input tidak dihapus permanen. Pembatalannya
 * WAJIB lewat App\Support\PengambilanBuffer::batalkan() supaya stok buffer
 * dikembalikan dan unit hasilnya ikut dibatalkan secara konsisten.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('buffer_requests', function (Blueprint $table) {
            $table->id();

            $table->string('no')->nullable()->unique();
            $table->date('tanggal');
            $table->string('no_po_pabrik')->nullable();

            // Dari gudang mana barang diambil, dan ke gudang mana ia dikirim.
            $table->foreignId('gudang_buffer_id')->constrained('gudangs')->restrictOnDelete();
            $table->foreignId('gudang_siap_edar_id')->constrained('gudangs')->restrictOnDelete();

            $table->boolean('lap_gudang_buffer')->default(true);
            $table->boolean('lap_gudang_siap_edar')->default(true);

            $table->text('catatan')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();

            $table->timestamps();
            $table->softDeletes();

            $table->index(['tanggal'], 'buffer_requests_tanggal_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('buffer_requests');
    }
};
