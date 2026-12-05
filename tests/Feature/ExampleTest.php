<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * Halaman root mengarahkan pengunjung ke area Web Admin, lalu ke halaman
     * login bila belum terautentikasi.
     */
    public function test_the_application_redirects_root_to_the_admin_area(): void
    {
        $response = $this->get('/');

        $response->assertRedirect('/admin/dashboard');
    }
}
