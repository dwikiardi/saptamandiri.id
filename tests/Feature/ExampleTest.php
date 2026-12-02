<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Akar domain tidak lagi menampilkan halaman welcome Laravel.
 *
 * Sejak routes/web.php mengarahkan `/` ke `/app`, tamu yang membuka
 * saptamandiri.id langsung mendarat di halaman login panel — bukan halaman
 * bawaan framework yang membingungkan klien.
 */
class ExampleTest extends TestCase
{
    public function test_akar_domain_diarahkan_ke_panel(): void
    {
        $this->get('/')->assertRedirect('/app');
    }
}
