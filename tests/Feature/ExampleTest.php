<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Smoke test: halaman utama publik harus bisa dirender.
     *
     * Catatan: sebelumnya trait RefreshDatabase hanya di-import, tidak
     * dipakai di dalam class, sehingga test ini menembak "/" tanpa
     * database dan selalu berakhir 500.
     */
    public function test_homepage_returns_successful_response(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
    }
}
