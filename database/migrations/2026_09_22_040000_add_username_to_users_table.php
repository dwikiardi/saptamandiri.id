<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Login panel memakai `username`, bukan `email`.
 * `email` dibuat nullable karena tidak lagi wajib diisi saat membuat user baru.
 *
 * PENTING — kenapa `up()` di bawah tanpa syarat:
 *
 * Sebelumnya baris `$table->string('email')->nullable()->change();` dibungkus
 * `if (Schema::getConnection()->getDriverName() === 'mysql')`. Di produksi
 * `DB_CONNECTION=mariadb`, sehingga `getDriverName()` mengembalikan string
 * `mariadb`, bukan `mysql`. Guard-nya selalu FALSE → `->change()` TIDAK PERNAH
 * jalan → kolom `users.email` tetap NOT NULL, padahal formulir Pengguna
 * membolehkan email dikosongkan. Akibatnya setiap "tambah pengguna" gagal:
 *
 *   SQLSTATE[23000]: Integrity constraint violation: 1048
 *   Column 'email' cannot be null
 *
 * Pelajaran: driver `mariadb` adalah driver tersendiri di Laravel 11+, jadi
 * `=== 'mysql'` adalah tes yang salah. Di sini guard-nya dibuang sekalian —
 * `->change()` sudah didukung native oleh MySQL, MariaDB, PostgreSQL, dan
 * SQLite di Laravel 11+ (SQLite melewati doctrine/dbal), jadi tidak perlu
 * dikondisikan. Satu perilaku untuk semua driver = tidak ada lagi cabang
 * diam-diam yang bisa menyimpang antara lokal dan produksi.
 *
 * Migrasi ini sudah tercatat sebagai "ran" di tabel `migrations`, jadi
 * memperbaiki berkasnya saja TIDAK mengubah database yang sudah jalan.
 * Perbaikan data dilakukan lewat migrasi terpisah
 * `2026_09_24_120000_make_email_nullable_on_users_table.php`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('username')->nullable()->unique()->after('name');
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->string('email')->nullable()->change();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->string('email')->nullable(false)->change();
        });

        Schema::table('users', function (Blueprint $table): void {
            $table->dropUnique(['username']);
            $table->dropColumn('username');
        });
    }
};
