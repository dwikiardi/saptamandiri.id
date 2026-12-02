<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Nominal yang DITERIMA finance saat verifikasi. Beda dari
        // total_ditransfer_* (anggaran yang harus ditransfer sales): kolom ini
        // mengunci angka nyata di bukti transfer, jadi selisih antrean
        // verifikasi tidak hilang kalau sales setor kurang/lebih.
        Schema::table('units', function (Blueprint $table): void {
            $table->decimal('nominal_diterima', 15, 2)
                ->nullable()
                ->after('bukti_transfer');
        });
    }

    public function down(): void
    {
        Schema::table('units', function (Blueprint $table): void {
            $table->dropColumn('nominal_diterima');
        });
    }
};
