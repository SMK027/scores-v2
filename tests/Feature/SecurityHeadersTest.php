<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SecurityHeadersTest extends TestCase
{
    use RefreshDatabase;

    public function test_web_pages_carry_security_headers(): void
    {
        $response = $this->get('/login');

        $response->assertHeader('X-Content-Type-Options', 'nosniff')
            ->assertHeader('X-Frame-Options', 'SAMEORIGIN')
            ->assertHeader('Referrer-Policy', 'strict-origin-when-cross-origin');
        $csp = (string) $response->headers->get('Content-Security-Policy');
        $this->assertStringContainsString("object-src 'none'", $csp);
        $this->assertStringContainsString("frame-ancestors 'self'", $csp);
        $response->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_hsts_is_sent_over_https_and_on_errors(): void
    {
        $this->get('https://localhost/login')->assertHeader('Strict-Transport-Security');
        $this->get('/page-inexistante')->assertNotFound()->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_https_behind_traefik_is_detected(): void
    {
        // Traefik (réseau Docker) termine le TLS : URL absolues en https (sinon la CSP bloque les assets) et HSTS.
        $this->withServerVariables(['REMOTE_ADDR' => '172.18.0.2', 'HTTP_X_FORWARDED_PROTO' => 'https'])
            ->get('http://scores.test/login')
            ->assertOk()
            ->assertHeader('Strict-Transport-Security')
            ->assertSee('https://scores.test/', false)
            ->assertDontSee('http://scores.test/', false);

        // Un client public ne peut pas se faire passer pour un proxy.
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.5', 'HTTP_X_FORWARDED_PROTO' => 'https'])
            ->get('http://scores.test/login')
            ->assertHeaderMissing('Strict-Transport-Security');
    }

    public function test_api_responses_carry_security_headers(): void
    {
        $this->getJson('/api/me')->assertHeader('X-Content-Type-Options', 'nosniff');
    }
}
