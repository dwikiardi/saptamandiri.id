<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Petugas pengeluaran (dokumen) + No. PO Pabrik & Lot Number per baris barang.
 *
 * Form Excel klien menaruh NO.PO Pabrik dan Lot number DI DALAM baris barang,
 * bukan di kepala dokumen: satu pengeluaran bisa memuat barang dari lot/PO yang
 * berbeda. Karena itu keduanya pindah ke `buffer_request_items`.
 *
 * Kolom lama di `buffer_requests` sengaja TIDAK dihapus: importer/konsol dan
 * dokumen lama masih menulis & membacanya, dan baris barang mengisinya sebagai
 * cadangan kalau barisnya sendiri tidak mengisi.
 *
 * `petugas_id` dipisah dari `user_id`: `user_id` mencatat AKUN yang menekan
 * simpan (jejak audit), sedangkan `petugas` adalah orang yang mengeluarkan
 * barang menurut form — di Excel keduanya bisa berbeda.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('buffer_requests', function (Blueprint $table) {
            $table->foreignId('petugas_id')->nullable()->after('user_id')
                ->constrained('users')->nullOnDelete();
        });

        Schema::table('buffer_request_items', function (Blueprint $table) {
            $table->string('no_po_pabrik')->nullable()->after('size');
            $table->string('lot_number')->nullable()->after('no_po_pabrik');
        });
    }

    public function down(): void
    {
        Schema::table('buffer_request_items', function (Blueprint $table) {
            $table->dropColumn(['no_po_pabrik', 'lot_number']);
        });

        Schema::table('buffer_requests', function (Blueprint $table) {
            $table->dropConstrainedForeignId('petugas_id');
        });
    }
};
