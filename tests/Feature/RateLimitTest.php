<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RateLimitTest extends TestCase
{
    use RefreshDatabase;

    public function test_forgot_password_is_throttled_per_ip(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/forgot-password', ['email' => "inconnu{$i}@example.com"]);
            $this->assertStringNotContainsString('Trop de tentatives', (string) (session('flash')['message'] ?? ''));
        }

        $this->from('/forgot-password')->post('/forgot-password', ['email' => 'encore@example.com'])
            ->assertRedirect('/forgot-password')
            ->assertHeader('Retry-After');
        $this->assertStringContainsString('Trop de tentatives', session('flash')['message']);

        // Une autre IP n'est pas concernée.
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.7'])
            ->post('/forgot-password', ['email' => 'autre@example.com']);
        $this->assertStringNotContainsString('Trop de tentatives', (string) (session('flash')['message'] ?? ''));
    }

    public function test_api_register_returns_json_429(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/register', []);
        }

        $this->postJson('/api/register', [])
            ->assertStatus(429)
            ->assertJson(['success' => false])
            ->assertHeader('Retry-After');
    }
}
