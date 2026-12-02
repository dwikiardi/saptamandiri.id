<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Verifikasi pengambilan buffer PINDAH KE UJUNG PENERIMA.
 *
 * Kolom persetujuan (approved_*) diganti kolom verifikasi penerimaan
 * (verified_*): yang mencocokkan barang dengan form bukan verifikator di atas
 * kertas, melainkan staf gudang yang benar-benar menerima barangnya.
 *
 * `qty_diterima` per baris adalah intinya: "dikirim 4, diterima 3" hanya bisa
 * tercatat kalau jumlah yang benar-benar datang punya kolomnya sendiri.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('buffer_requests', function (Blueprint $table) {
            $table->dropForeign(['approved_by_id']);
            $table->dropIndex('buffer_requests_status_index');
            $table->dropColumn(['approved_at', 'approved_by_id', 'rejection_reason']);
        });

        Schema::table('buffer_requests', function (Blueprint $table) {
            $table->timestamp('verified_at')->nullable()->after('status');
            $table->foreignId('verified_by_id')->nullable()->after('verified_at')
                ->constrained('users')->nullOnDelete();
            $table->text('catatan_verifikasi')->nullable()->after('verified_by_id');
            $table->text('catatan_selisih')->nullable()->after('catatan_verifikasi');

            $table->index('status', 'buffer_requests_status_index');
        });

        Schema::table('buffer_request_items', function (Blueprint $table) {
            $table->unsignedInteger('qty_diterima')->nullable()->after('qty');
        });

        Schema::table('buffer_requests', function (Blueprint $table) {
            $table->string('status')->default('dikirim')->change();
        });

        // Seluruh baris yang ada saat ini dibuat di bawah alur LAMA, di mana stok
        // sudah terpotong dan unitnya sudah lahir berstatus Ready. Menandainya
        // 'dikirim' akan membuat staf gudang mencocokkan barang yang unitnya sudah
        // dijual, dan setiap dokumen lama berubah jadi "menunggu verifikasi" yang
        // tidak akan pernah selesai. Jadi semuanya langsung 'diterima', dan jumlah
        // diterimanya diisi sama dengan jumlah yang dikirim.
        DB::table('buffer_requests')->update(['status' => 'diterima']);

        DB::table('buffer_request_items')->update(['qty_diterima' => DB::raw('qty')]);
    }

    public function down(): void
    {
        Schema::table('buffer_request_items', function (Blueprint $table) {
            $table->dropColumn('qty_diterima');
        });

        Schema::table('buffer_requests', function (Blueprint $table) {
            $table->dropForeign(['verified_by_id']);
            $table->dropIndex('buffer_requests_status_index');
            $table->dropColumn(['verified_at', 'verified_by_id', 'catatan_verifikasi', 'catatan_selisih']);
        });

        Schema::table('buffer_requests', function (Blueprint $table) {
            $table->string('status')->default('pending')->change();
            $table->timestamp('approved_at')->nullable()->after('status');
            $table->foreignId('approved_by_id')->nullable()->after('approved_at')
                ->constrained('users')->nullOnDelete();
            $table->text('rejection_reason')->nullable()->after('approved_by_id');
            $table->index('status', 'buffer_requests_status_index');
        });
    }
};
