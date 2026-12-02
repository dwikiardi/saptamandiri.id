<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('filter_tersimpan', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->string('tabel');
            $table->json('filters')->nullable();
            $table->timestamps();
            $table->unique(['user_id', 'tabel']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('filter_tersimpan');
    }
};
