<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Jejak setiap perubahan stok buffer (masuk / keluar / penyesuaian).
 *
 * Tanpa tabel ini, pertanyaan "kemarin 156, sekarang 145, ke mana 11?" tidak
 * bisa dijawab. `buffer_stocks` hanya menyimpan angka terkini; riwayatnya di sini.
 *
 * `qty_sebelum` & `qty_sesudah` sengaja ikut disimpan, bukan dihitung ulang saat
 * dibaca: kalau ada dua perubahan yang saling menutupi (masuk 5 lalu keluar 5),
 * angka berjalan yang dihitung ulang akan menyesatkan. Snapshot membuat baris
 * riwayat bisa dipercaya sendirian.
 *
 * `buffer_request_id` nullable: stok masuk dari pabrik tidak punya dokumen
 * pengambilan, sedangkan stok keluar punya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('buffer_stock_movements', function (Blueprint $table) {
            $table->id();

            // Diisi setelah stok terkunci; kalau stoknya dihapus, riwayatnya
            // tetap berguna, jadi nullOnDelete (bukan cascade).
            $table->foreignId('buffer_stock_id')->nullable()->constrained('buffer_stocks')->nullOnDelete();

            $table->foreignId('gudang_id')->constrained('gudangs')->restrictOnDelete();
            $table->foreignId('barang_id')->constrained('barangs')->restrictOnDelete();
            $table->foreignId('barang_varian_id')->constrained('barang_varians')->restrictOnDelete();

            $table->string('tipe');
            $table->integer('qty');
            $table->integer('qty_sebelum');
            $table->integer('qty_sesudah');

            $table->date('tanggal');
            $table->string('no_po_pabrik')->nullable();

            $table->foreignId('buffer_request_id')->nullable()->constrained('buffer_requests')->nullOnDelete();
            $table->string('kode_gb_awal')->nullable();
            $table->string('kode_gb_akhir')->nullable();

            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('catatan')->nullable();

            $table->timestamps();

            $table->index(['gudang_id', 'barang_varian_id', 'tanggal'], 'bsm_gudang_varian_tanggal_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('buffer_stock_movements');
    }
};
