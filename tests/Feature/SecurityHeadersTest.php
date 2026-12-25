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

    public function test_api_responses_carry_security_headers(): void
    {
        $this->getJson('/api/me')->assertHeader('X-Content-Type-Options', 'nosniff');
    }
}
