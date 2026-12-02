<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Lot number pada dokumen pengambilan buffer.
 *
 * Diisi manual oleh operator, sama seperti No. PO Pabrik — bukan hasil hitungan
 * sistem. Nilainya menempel pada DOKUMEN (satu lot untuk satu pengambilan),
 * bukan per baris barang, mengikuti bentuk No. PO Pabrik yang sudah ada.
 *
 * Nullable: pengambilan tanpa lot tetap sah, karena tidak semua barang dari
 * pabrik punya nomor lot.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('buffer_requests', function (Blueprint $table) {
            $table->string('lot_number')->nullable()->after('no_po_pabrik');
        });
    }

    public function down(): void
    {
        Schema::table('buffer_requests', function (Blueprint $table) {
            $table->dropColumn('lot_number');
        });
    }
};
