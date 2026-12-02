<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('role')->default('gudang')->after('username');
            $table->foreignId('gudang_id')->nullable()->after('role')
                ->constrained('gudangs')->nullOnDelete();
            $table->foreignId('marketing_id')->nullable()->after('gudang_id')
                ->constrained('marketings')->nullOnDelete();
            $table->boolean('aktif')->default(true)->after('marketing_id');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropConstrainedForeignId('marketing_id');
            $table->dropConstrainedForeignId('gudang_id');
            $table->dropColumn(['role', 'aktif']);
        });
    }
};
