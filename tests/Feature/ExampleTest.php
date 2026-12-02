<?php

namespace Tests\Feature;

// use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExampleTest extends TestCase
{
    /**
     * A basic test example.
     */
    public function test_the_application_returns_a_successful_response(): void
    {
        $response = $this->get('/');

        $response->assertStatus(200);
    }

    public function test_assets_use_https_when_served_through_a_trusted_proxy(): void
    {
        $response = $this->withServerVariables(['REMOTE_ADDR' => '127.0.0.1'])
            ->withHeaders([
                'X-Forwarded-Host' => 'example.ngrok-free.dev',
                'X-Forwarded-Proto' => 'https',
            ])
            ->get('/');

        $response->assertOk()
            ->assertSee('href="https://example.ngrok-free.dev/build/assets/app-', false);
    }
}
