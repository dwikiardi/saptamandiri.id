<?php

namespace Tests;

use Illuminate\Foundation\Testing\TestCase as BaseTestCase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

abstract class TestCase extends BaseTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        /**
         * Cache store pengujian bersifat in-memory dan TIDAK ikut ter-rollback
         * oleh RefreshDatabase. Tanpa flush, nilai Setting dari test sebelumnya
         * bisa bocor ke test berikutnya.
         */
        Cache::flush();

        /**
         * `MenuAkses::boleh()` FAIL-OPEN saat permission `menu:*` belum ada,
         * tetapi tertutup begitu tabel permission terisi sebagian. Karena
         * `User::saved()` juga melempar RoleDoesNotExist bila baris role belum
         * ada, database test yang baru dimigrasi harus memperoleh matriks menu
         * yang sama dengan produksi — kalau tidak, hasil test menyesatkan.
         */
        if (Schema::hasTable('roles')) {
            app(\Database\Seeders\MenuAksesSeeder::class)->run();
        }
    }
}
