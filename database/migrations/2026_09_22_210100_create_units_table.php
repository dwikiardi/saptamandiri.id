<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Ledger aset — INTI SISTEM (Plan §1.2 & §2).
 *
 * Satu baris = satu unit fisik dengan Kode GB unik.
 *
 * Keputusan desain penting:
 * - Kolom harga (`price_list`, `setor_smi`, `harga_pokok`, `profit_smi`) adalah
 *   SNAPSHOT saat unit dicatat, bukan lookup ke master. Kalau harga master
 *   diubah tahun depan, laporan penjualan lama tidak ikut berubah.
 * - Skema tim/leader disimpan sebagai satu boolean `dengan_tim_leader`, bukan
 *   teks pilihan. Di Excel teksnya tidak konsisten ("Tim/Leader" vs
 *   "Dengan Tim/Leader"), sehingga bonus 10% pada jalur Regular praktis tidak
 *   pernah aktif. Boolean membuat salah ketik mustahil.
 * - `gudang_id` adalah relasi ke tabel gudangs, bukan teks bebas seperti di
 *   flowchart. Teks bebas membuat scoping "aset di gudang saya" mustahil.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('units', function (Blueprint $table) {
            $table->id();
            $table->string('kode_gb')->unique();

            // ---- Isian gudang (Barang Masuk) ----
            $table->foreignId('barang_id')->constrained('barangs')->restrictOnDelete();
            $table->foreignId('barang_varian_id')->constrained('barang_varians')->restrictOnDelete();
            $table->foreignId('gudang_id')->constrained('gudangs')->restrictOnDelete();
            $table->date('tanggal_masuk');
            $table->string('rt_lt_univ')->nullable();
            $table->string('size')->nullable();
            $table->string('brand')->nullable();
            $table->string('no_po_pabrik')->nullable();
            $table->string('lot_number')->nullable();
            $table->string('lokasi_detail')->nullable();
            $table->date('tgl_dikirim')->nullable();

            // ---- Status & penjualan (gudang) ----
            $table->string('status')->default('ready');
            $table->date('tgl_terjual')->nullable();
            $table->string('via')->nullable();
            $table->foreignId('marketing_id')->nullable()->constrained('marketings')->nullOnDelete();
            $table->string('tim')->nullable();

            // ---- Snapshot harga (tidak boleh berubah walau master berubah) ----
            $table->decimal('price_list', 15, 2)->default(0);
            $table->decimal('setor_smi', 15, 2)->default(0);
            $table->decimal('harga_pokok', 15, 2)->default(0);
            $table->decimal('profit_smi', 15, 2)->default(0);

            // ---- Blok Regular (admin) ----
            $table->decimal('nilai_ppn_11_reg', 15, 2)->nullable();
            $table->decimal('tim_leader_reg', 15, 2)->nullable();
            $table->decimal('total_ditransfer_reg', 15, 2)->nullable();

            // ---- Blok Rumah Sakit (admin) ----
            $table->foreignId('customer_id')->nullable()->constrained('customers')->nullOnDelete();
            $table->string('no_invoice')->nullable();
            $table->decimal('nilai_invoice', 15, 2)->nullable();
            $table->boolean('ppn_rs_manual')->default(false);
            $table->decimal('nilai_ppn_11_rs', 15, 2)->nullable();
            $table->decimal('tim_leader_rs', 15, 2)->nullable();
            $table->decimal('total_ditransfer_rs', 15, 2)->nullable();

            // ---- Skema (1 toggle, menggantikan teks skema Excel yang rawan) ----
            $table->boolean('dengan_tim_leader')->default(false);

            // ---- Blok Donasi (admin) ----
            $table->string('ke_dokter_siapa')->nullable();
            $table->decimal('harga_yang_dibayar', 15, 2)->nullable();

            // ---- Pembayaran ----
            $table->string('status_pembayaran')->nullable();
            $table->date('tgl_transfer_ke_smi')->nullable();

            $table->text('catatan')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();

            // Laporan menyaring per gudang+status dan per periode terjual.
            $table->index(['gudang_id', 'status']);
            $table->index(['status', 'tgl_terjual']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('units');
    }
};
