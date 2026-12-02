<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Seri nomor dipisah: K (barang keluar) dan M (barang masuk) masing-masing
 * punya urutan sendiri — penginputan barang masuk tidak boleh menggeser nomor
 * pengeluaran. `last_number` dipecah jadi `last_keluar` + `last_masuk`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('buffer_request_sequences', function (Blueprint $table) {
            $table->unsignedBigInteger('last_keluar')->default(0)->after('tahun');
            $table->unsignedBigInteger('last_masuk')->default(0)->after('last_keluar');
        });

        DB::table('buffer_request_sequences')
            ->update(['last_keluar' => DB::raw('last_number')]);

        Schema::table('buffer_request_sequences', function (Blueprint $table) {
            $table->dropColumn('last_number');
        });
    }

    public function down(): void
    {
        Schema::table('buffer_request_sequences', function (Blueprint $table) {
            $table->unsignedBigInteger('last_number')->default(0)->after('tahun');
        });

        DB::table('buffer_request_sequences')
            ->update(['last_number' => DB::raw('last_keluar')]);

        Schema::table('buffer_request_sequences', function (Blueprint $table) {
            $table->dropColumn(['last_keluar', 'last_masuk']);
        });
    }
};
