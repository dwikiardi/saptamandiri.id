<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Riwayat: kolom persetujuan (approved_*) diperkenalkan di sini, lalu diganti
 * oleh alur verifikasi penerimaan di migrasi berikutnya (verified_*).
 *
 * Sengaja memakai STRING literal, bukan `BufferRequestStatus::Pending->value`.
 * Nilai enum-nya sudah tidak ada lagi (status Pending/Approved/Rejected
 * dihapus), dan migrasi ini tetap harus bisa dijalankan dari nol di database
 * tes — migrasi yang menunjuk ke case enum yang sudah dihapus akan meledak
 * `migrate:fresh`, bukan cuma di produksi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('buffer_requests', function (Blueprint $table) {
            $table->string('status')->default('pending')->after('user_id');
            $table->timestamp('approved_at')->nullable()->after('status');
            $table->foreignId('approved_by_id')->nullable()->after('approved_at')
                ->constrained('users')->nullOnDelete();
            $table->text('rejection_reason')->nullable()->after('approved_by_id');

            $table->index('status', 'buffer_requests_status_index');
        });

        // Dokumen yang sudah ada dibuat SEBELUM alur persetujuan: stoknya sudah
        // terpotong dan unitnya sudah lahir. Membiarkannya berstatus 'pending'
        // akan membuat verifikator menyetujui dokumen yang efeknya sudah
        // terjadi — stok terpotong dua kali, unit lahir dua kali. Jadi seluruh
        // baris lama ditandai 'approved'.
        DB::table('buffer_requests')->update([
            'status' => 'approved',
            'approved_at' => now(),
        ]);
    }

    public function down(): void
    {
        Schema::table('buffer_requests', function (Blueprint $table) {
            $table->dropForeign(['approved_by_id']);
            $table->dropIndex('buffer_requests_status_index');
            $table->dropColumn(['status', 'approved_at', 'approved_by_id', 'rejection_reason']);
        });
    }
};
