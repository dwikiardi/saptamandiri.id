<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Rincian pengambilan buffer — satu baris per produk+varian (Plan §2).
 *
 * Isinya persis kolom form Excel klien: barang, RT/LT/Univ, size, jumlah pcs,
 * no PO pabrik, dan Kode GB hasilnya.
 *
 * `rt_lt_univ` & `size` DISIMPAN di sini meski sudah ada varian, karena master
 * varian tidak memuatnya: tabel `barang_varians` hanya punya kode_varian &
 * nama_varian. Di Excel keduanya diisi tangan per baris (satu varian bisa
 * punya kombinasi RT/LT/Univ berbeda), jadi menghapusnya berarti kehilangan
 * data yang memang dicatat klien. Disimpan sebagai teks di baris rincian —
 * bukan di master — supaya memperbaiki master tidak menulis ulang riwayat.
 *
 * `kode_gb_awal` / `kode_gb_akhir`: pengambilan bisa lebih dari 1 pcs dan tiap
 * pcs dapat satu Kode GB. Yang disimpan adalah RENTANG-nya (mis. GB-00021 –
 * GB-00030), bukan 10 baris — sama seperti admin mencatatnya di Excel. Unit
 * fisiknya sendiri tetap tercipta per pcs di tabel `units`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('buffer_request_items', function (Blueprint $table) {
            $table->id();

            $table->foreignId('buffer_request_id')->constrained('buffer_requests')->cascadeOnDelete();
            $table->foreignId('barang_id')->constrained('barangs')->restrictOnDelete();
            $table->foreignId('barang_varian_id')->constrained('barang_varians')->restrictOnDelete();

            $table->string('rt_lt_univ')->nullable();
            $table->string('size')->nullable();

            $table->integer('qty');

            $table->string('kode_gb_awal')->nullable();
            $table->string('kode_gb_akhir')->nullable();

            $table->timestamps();

            $table->index(['buffer_request_id', 'barang_id'], 'bri_request_barang_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('buffer_request_items');
    }
};
