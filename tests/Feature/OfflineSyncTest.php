<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Services\Jwt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * File hors connexion du mobile : idempotence des écritures et synchronisation groupée (/api/sync).
 */
class OfflineSyncTest extends TestCase
{
    use RefreshDatabase;

    private User $owner;
    private int $spaceId;
    private int $typeId;
    private int $alice;
    private int $bob;

    protected function setUp(): void
    {
        parent::setUp();

        $this->owner = $this->createUser(['username' => 'proprio']);
        $this->spaceId = DB::table('spaces')->insertGetId(['name' => 'Club', 'created_by' => $this->owner->id]);
        DB::table('space_members')->insert(['space_id' => $this->spaceId, 'user_id' => $this->owner->id, 'role' => 'admin']);
        $this->typeId = DB::table('game_types')->insertGetId(['space_id' => $this->spaceId, 'name' => 'Belote', 'win_condition' => 'highest_score']);
        $this->alice = DB::table('players')->insertGetId(['space_id' => $this->spaceId, 'name' => 'Alice']);
        $this->bob = DB::table('players')->insertGetId(['space_id' => $this->spaceId, 'name' => 'Bob']);
    }

    /** @return array<string, string> */
    private function auth(?User $user = null, ?string $key = null): array
    {
        $headers = ['Authorization' => 'Bearer ' . Jwt::encode(['user_id' => ($user ?? $this->owner)->id])];
        if ($key !== null) {
            $headers['Idempotency-Key'] = $key;
        }

        return $headers;
    }

    private function gameBody(): array
    {
        return ['game_type_id' => $this->typeId, 'player_ids' => [$this->alice, $this->bob]];
    }

    public function test_same_key_is_applied_once_and_replayed(): void
    {
        $first = $this->postJson("/api/spaces/{$this->spaceId}/games", $this->gameBody(), $this->auth(key: 'cle-partie-0001'));
        $first->assertCreated();
        $second = $this->postJson("/api/spaces/{$this->spaceId}/games", $this->gameBody(), $this->auth(key: 'cle-partie-0001'));

        $second->assertCreated()->assertHeader('Idempotent-Replay', 'true');
        $this->assertSame($first->json('game.id'), $second->json('game.id'));
        $this->assertSame(1, DB::table('games')->where('space_id', $this->spaceId)->count());

        // Sans clé, ou avec une autre clé : nouvelle partie.
        $this->postJson("/api/spaces/{$this->spaceId}/games", $this->gameBody(), $this->auth(key: 'cle-partie-0002'))->assertCreated();
        $this->assertSame(2, DB::table('games')->where('space_id', $this->spaceId)->count());
    }

    public function test_keys_are_scoped_per_account_and_errors_are_not_memorised(): void
    {
        $other = $this->createUser(['username' => 'autre']);
        // Même clé, autre compte (sans accès à l'espace) : exécutée pour ce compte, donc refusée.
        $this->postJson("/api/spaces/{$this->spaceId}/games", $this->gameBody(), $this->auth(key: 'cle-partagee-01'))->assertCreated();
        $this->postJson("/api/spaces/{$this->spaceId}/games", $this->gameBody(), $this->auth($other, 'cle-partagee-01'))->assertStatus(403);

        // Une erreur libère la clé : le nouvel essai est réellement exécuté.
        $this->postJson("/api/spaces/{$this->spaceId}/games", ['game_type_id' => 999999, 'player_ids' => [$this->alice]], $this->auth(key: 'cle-erreur-0001'))
            ->assertStatus(400);
        $this->assertDatabaseMissing('idempotency_keys', ['idem_key' => 'cle-erreur-0001']);

        // Clé réutilisée pour une autre requête : refusée.
        $this->putJson("/api/spaces/{$this->spaceId}/games/1/status", ['status' => 'paused'], $this->auth(key: 'cle-partagee-01'))
            ->assertStatus(422)->assertJsonPath('code', 'idempotency_mismatch');
    }

    public function test_sync_replays_a_chain_with_local_references(): void
    {
        $actions = [
            ['key' => 'sync-game-00001', 'method' => 'POST', 'path' => "/api/spaces/{$this->spaceId}/games", 'body' => $this->gameBody(), 'produces' => ['ref' => 'L1', 'field' => 'game.id']],
            ['key' => 'sync-round-0001', 'method' => 'POST', 'path' => "/api/spaces/{$this->spaceId}/games/{{L1}}/rounds", 'body' => new \stdClass(), 'produces' => ['ref' => 'L2', 'field' => 'round.id']],
            ['key' => 'sync-score-0001', 'method' => 'PUT', 'path' => "/api/spaces/{$this->spaceId}/games/{{L1}}/rounds/{{L2}}/scores", 'body' => ['scores' => [$this->alice => 12, $this->bob => 5]]],
        ];

        $response = $this->postJson('/api/sync', ['actions' => $actions], $this->auth());
        $response->assertOk()->assertJsonPath('stopped', false);
        $this->assertSame([201, 201, 200], array_column($response->json('results'), 'status'));

        $gameId = (int) $response->json('refs.L1');
        $roundId = (int) $response->json('refs.L2');
        $this->assertSame($gameId, (int) DB::table('rounds')->where('id', $roundId)->value('game_id'));
        $this->assertSame(12.0, (float) DB::table('round_scores')->where(['round_id' => $roundId, 'player_id' => $this->alice])->value('score'));

        // Réponse perdue puis renvoi complet : rien n'est appliqué deux fois, les références sont retrouvées.
        $again = $this->postJson('/api/sync', ['actions' => $actions], $this->auth());
        $again->assertOk()->assertJsonPath('refs.L1', $gameId)->assertJsonPath('results.0.replayed', true);
        $this->assertSame(1, DB::table('games')->where('space_id', $this->spaceId)->count());
        $this->assertSame(1, DB::table('rounds')->where('game_id', $gameId)->count());
    }

    public function test_sync_reports_conflicts_and_dependent_failures(): void
    {
        $response = $this->postJson('/api/sync', ['actions' => [
            ['key' => 'sync-bad-game-01', 'method' => 'POST', 'path' => "/api/spaces/{$this->spaceId}/games", 'body' => ['game_type_id' => 999999, 'player_ids' => [$this->alice]], 'produces' => ['ref' => 'L7', 'field' => 'game.id']],
            ['key' => 'sync-dep-round-1', 'method' => 'POST', 'path' => "/api/spaces/{$this->spaceId}/games/{{L7}}/rounds"],
            ['key' => 'sync-injection-1', 'method' => 'POST', 'path' => '/api/sync'],
            ['key' => 'sync-get-000001', 'method' => 'GET', 'path' => "/api/spaces/{$this->spaceId}/games"],
        ]], $this->auth());

        $response->assertOk()->assertJsonPath('stopped', false);
        $this->assertSame([400, 424, 422, 422], array_column($response->json('results'), 'status'));
    }

    public function test_sync_stops_at_transient_errors_and_requires_a_token(): void
    {
        $this->postJson('/api/sync', ['actions' => [['key' => 'sans-jeton-001', 'method' => 'POST', 'path' => '/api/spaces']]])->assertStatus(401);

        $expired = ['Authorization' => 'Bearer ' . Jwt::encode(['user_id' => $this->owner->id], -10)];
        $this->postJson('/api/sync', ['actions' => [['key' => 'jeton-expire-1', 'method' => 'POST', 'path' => '/api/spaces']]], $expired)->assertStatus(401);

        // Utilisateur supprimé entre-temps : 401 sur la première action, la suivante n'est pas tentée.
        $ghost = $this->createUser(['username' => 'fantome']);
        $headers = $this->auth($ghost);
        DB::table('users')->where('id', $ghost->id)->delete();
        $response = $this->postJson('/api/sync', ['actions' => [
            ['key' => 'fantome-00001', 'method' => 'POST', 'path' => "/api/spaces/{$this->spaceId}/games", 'body' => $this->gameBody()],
            ['key' => 'fantome-00002', 'method' => 'POST', 'path' => "/api/spaces/{$this->spaceId}/games", 'body' => $this->gameBody()],
        ]], $headers);
        $response->assertOk()->assertJsonPath('stopped', true)->assertJsonCount(1, 'results')->assertJsonPath('results.0.status', 401);
    }

    public function test_purge_command_removes_old_keys(): void
    {
        DB::table('idempotency_keys')->insert([
            ['scope' => 'user:1', 'idem_key' => 'ancienne-cle-1', 'method' => 'POST', 'path' => '/api/x', 'created_at' => now()->subDays(8)],
            ['scope' => 'user:1', 'idem_key' => 'recente-cle-01', 'method' => 'POST', 'path' => '/api/x', 'created_at' => now()->subDay()],
        ]);

        $this->artisan('scores:purge-idempotency-keys')->assertSuccessful();

        $this->assertDatabaseMissing('idempotency_keys', ['idem_key' => 'ancienne-cle-1']);
        $this->assertDatabaseHas('idempotency_keys', ['idem_key' => 'recente-cle-01']);
    }
}
