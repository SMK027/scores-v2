<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class ErrorResponseTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Route::get('/api/_test/boom', fn () => throw new \RuntimeException('SQLSTATE secret détaillé'));
        Route::middleware('web')->get('/_test/boom', fn () => throw new \RuntimeException('SQLSTATE secret détaillé'));
    }

    public function test_api_errors_are_generic_without_debug(): void
    {
        config(['app.debug' => false]);

        $this->getJson('/api/_test/boom')
            ->assertStatus(500)
            ->assertExactJson(['success' => false, 'message' => 'Erreur interne du serveur.']);

        $this->getJson('/api/route-inexistante')
            ->assertNotFound()
            ->assertExactJson(['success' => false, 'message' => 'Ressource introuvable.']);
    }

    public function test_web_errors_hide_details_without_debug(): void
    {
        config(['app.debug' => false]);

        $this->get('/_test/boom')->assertStatus(500)->assertDontSee('SQLSTATE');
        $this->get('/page-inexistante')->assertNotFound()->assertDontSee('could not be found');
    }

    public function test_api_controller_errors_keep_their_message(): void
    {
        $this->getJson('/api/me')->assertStatus(401)->assertJson(['success' => false]);
    }
}
