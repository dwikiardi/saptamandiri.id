<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('barangs', function (Blueprint $table) {
            $table->id();
            $table->string('nama')->unique();
            $table->string('keterangan')->nullable();
            $table->string('brand')->nullable();
            $table->string('no_reg_akl')->nullable();
            $table->date('masa_berlaku')->nullable();
            $table->string('hs_code')->nullable();
            $table->boolean('aktif')->default(true);
            $table->timestamps();
        });

        Schema::create('barang_varians', function (Blueprint $table) {
            $table->id();
            $table->foreignId('barang_id')->constrained('barangs')->cascadeOnDelete();
            $table->string('kode_varian');
            $table->string('nama_varian')->default('');
            $table->string('tipe_excel')->nullable();
            $table->decimal('price_list', 15, 2)->default(0);
            $table->decimal('setor_smi', 15, 2)->default(0);
            $table->decimal('harga_pokok', 15, 2)->default(0);
            $table->decimal('profit_smi', 15, 2)->default(0);
            $table->unsignedSmallInteger('sumber_no')->nullable()->unique();
            $table->boolean('aktif')->default(true);
            $table->timestamps();

            $table->unique(['barang_id', 'kode_varian', 'nama_varian'], 'varians_unik');
            $table->index('kode_varian');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('barang_varians');
        Schema::dropIfExists('barangs');
    }
};
