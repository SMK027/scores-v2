<?php

namespace Tests\Feature;

use App\Services\Jwt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ApiTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_returns_jwt_usable_on_protected_routes(): void
    {
        $user = $this->createUser();

        $token = $this->postJson('/api/login', ['email' => $user->email, 'password' => 'Secret!Passw0rd'])
            ->assertOk()
            ->assertJsonPath('success', true)
            ->json('token');

        $this->withToken($token)->getJson('/api/me')->assertOk()->assertJsonPath('user.id', $user->id);
    }

    public function test_protected_route_requires_token(): void
    {
        $this->getJson('/api/spaces')->assertUnauthorized()->assertJsonPath('success', false);
        $this->withToken('invalide')->getJson('/api/spaces')->assertUnauthorized();
    }

    public function test_space_and_players_through_api(): void
    {
        $user = $this->createUser();
        $headers = ['Authorization' => 'Bearer '.Jwt::encode(['user_id' => $user->id])];

        $this->postJson('/api/spaces', ['name' => 'Club', 'description' => ''], $headers)->assertSuccessful();
        $spaceId = (int) DB::table('spaces')->where('name', 'Club')->value('id');

        $this->getJson('/api/spaces', $headers)->assertOk()->assertJsonFragment(['name' => 'Club']);
        $this->postJson("/api/spaces/{$spaceId}/players", ['name' => 'Chloé'], $headers)->assertSuccessful();
        $this->getJson("/api/spaces/{$spaceId}/players", $headers)->assertOk()->assertJsonFragment(['name' => 'Chloé']);

        $outsider = ['Authorization' => 'Bearer '.Jwt::encode(['user_id' => $this->createUser()->id])];
        $this->getJson("/api/spaces/{$spaceId}", $outsider)->assertForbidden();
    }

    public function test_cors_preflight(): void
    {
        $this->options('/api/spaces', [], ['Origin' => 'http://app.local', 'Access-Control-Request-Method' => 'GET'])
            ->assertNoContent()
            ->assertHeader('Access-Control-Allow-Origin', '*');
    }

    public function test_banned_user_token_is_rejected(): void
    {
        $user = $this->createUser();
        DB::table('user_bans')->insert(['user_id' => $user->id, 'reason' => 'Test', 'banned_by' => $user->id, 'expires_at' => null]);

        $this->withToken(Jwt::encode(['user_id' => $user->id]))->getJson('/api/me')->assertForbidden();
    }
}
