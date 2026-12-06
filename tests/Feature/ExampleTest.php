<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Halaman root adalah halaman publik "Cek Status Pembayaran" (bukan lagi
     * pengalihan ke area Web Admin), sehingga pengunjung dapat memeriksa
     * tagihannya tanpa login.
     */
    public function test_the_application_serves_the_public_status_page(): void
    {
        $response = $this->get('/');

        $response->assertOk()
            ->assertSee('Cek Status Pembayaran')
            ->assertSee('Masuk');
    }
}
