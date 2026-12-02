<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Perbaikan nyata untuk bug "tambah pengguna gagal".
 *
 * `2026_09_22_040000_add_username_to_users_table` bermaksud membuat
 * `users.email` nullable, tetapi baris `->change()`-nya dibungkus guard
 * `getDriverName() === 'mysql'`. Produksi memakai `DB_CONNECTION=mariadb`,
 * yang di Laravel 11+ mengembalikan string `mariadb` — guard selalu FALSE,
 * jadi kolomnya tidak pernah berubah. Karena migrasi itu sudah tercatat
 * "ran", memperbaiki berkasnya tidak berpengaruh ke database yang sudah
 * jalan; perubahan skema harus lewat migrasi baru seperti ini.
 *
 * Tanpa ini, formulir Pengguna menampilkan field Email sebagai opsional
 * (`->email()->maxLength(255)->unique()` — tanpa `required()`), lalu INSERT
 * gagal dengan:
 *
 *   SQLSTATE[23000]: Integrity constraint violation: 1048
 *   Column 'email' cannot be null
 *
 * `email` tetap UNIQUE dan tetap boleh diisi — hanya NULL yang kini diterima,
 * dan MySQL/MariaDB mengizinkan banyak baris NULL pada kolom UNIQUE.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('email')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('email')->nullable(false)->change();
        });
    }
};
