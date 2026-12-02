<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('setorans', function (Blueprint $table) {
            $table->id();
            $table->string('no')->nullable()->unique();
            $table->foreignId('marketing_id')->constrained('marketings')->restrictOnDelete();
            $table->date('periode_mulai');
            $table->date('periode_akhir');
            $table->decimal('total', 15, 2)->default(0);
            $table->unsignedInteger('jumlah_gb')->default(0);
            $table->string('status')->default('pending');
            $table->string('bukti_transfer')->nullable();
            $table->date('tgl_setor')->nullable();
            $table->text('catatan')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->softDeletes();
            $table->index('status');
        });

        Schema::create('setoran_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('setoran_id')->constrained('setorans')->cascadeOnDelete();
            $table->foreignId('unit_id')->constrained('units')->restrictOnDelete();
            $table->decimal('nilai', 15, 2)->default(0);
            $table->timestamps();
            $table->unique(['setoran_id', 'unit_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('setoran_items');
        Schema::dropIfExists('setorans');
    }
};
