<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Parcours complet d'une compétition sur le site : création par l'organisateur,
 * inscriptions, arbitrage (partie, manche, scores), classement et fermeture de session.
 */
class CompetitionFlowTest extends TestCase
{
    use RefreshDatabase;

    private User $organiser;
    private int $spaceId;
    private int $typeId;
    private int $alice;
    private int $bob;

    protected function setUp(): void
    {
        parent::setUp();

        $this->organiser = $this->createUser(['username' => 'orga', 'global_role' => 'moderator']);
        $this->spaceId = DB::table('spaces')->insertGetId(['name' => 'Club', 'created_by' => $this->organiser->id]);
        DB::table('space_members')->insert(['space_id' => $this->spaceId, 'user_id' => $this->organiser->id, 'role' => 'admin']);
        $this->typeId = DB::table('game_types')->insertGetId(['space_id' => $this->spaceId, 'name' => 'Belote', 'win_condition' => 'highest_score']);
        $this->alice = DB::table('players')->insertGetId(['space_id' => $this->spaceId, 'name' => 'Alice']);
        $this->bob = DB::table('players')->insertGetId(['space_id' => $this->spaceId, 'name' => 'Bob']);
    }

    /**
     * Crée une compétition active avec deux inscrits ; renvoie [id, mot de passe arbitre].
     *
     * @return array{0: int, 1: string}
     */
    private function competition(): array
    {
        $base = "/spaces/{$this->spaceId}/competitions";
        $response = $this->actingAs($this->organiser)->post("{$base}/create", [
            'name' => 'Coupe d\'hiver', 'starts_at' => now()->subHour()->format('Y-m-d\TH:i'), 'ends_at' => now()->addDay()->format('Y-m-d\TH:i'),
            'allowed_game_type_ids' => [$this->typeId], 'referee_names' => ['Arbitre'], 'referee_emails' => [''], 'referee_user_ids' => [''],
        ]);
        $competitionId = (int) DB::table('competitions')->where('space_id', $this->spaceId)->value('id');
        $response->assertRedirect("{$base}/{$competitionId}");
        $password = session('referee_passwords')[0]['password'];

        $this->actingAs($this->organiser)->post("{$base}/{$competitionId}/activate")->assertRedirect();
        foreach ([$this->alice, $this->bob] as $playerId) {
            $this->actingAs($this->organiser)->post("{$base}/{$competitionId}/participants/add", ['player_id' => $playerId])->assertRedirect();
        }
        $this->assertSame('active', DB::table('competitions')->where('id', $competitionId)->value('status'));
        $this->assertSame(2, DB::table('competition_players')->where('competition_id', $competitionId)->count());

        return [$competitionId, $password];
    }

    private function refereeLogin(int $competitionId, string $password): void
    {
        auth()->logout();
        $this->post('/competition/login', ['competition_id' => $competitionId, 'session_number' => 1, 'password' => $password])
            ->assertRedirect('/competition/dashboard');
    }

    public function test_full_refereed_game_updates_the_ranking(): void
    {
        [$competitionId, $password] = $this->competition();
        $this->refereeLogin($competitionId, $password);

        $this->get('/competition/dashboard')->assertOk()->assertSee('Alice')->assertSee('Bob');

        $this->post('/competition/games/create', ['game_type_id' => $this->typeId, 'player_ids' => [$this->alice, $this->bob]]);
        $gameId = (int) DB::table('games')->where('competition_id', $competitionId)->value('id');
        $this->assertGreaterThan(0, $gameId);
        $this->assertNull(DB::table('games')->where('id', $gameId)->value('created_by'));

        $this->post("/competition/games/{$gameId}/rounds/create")->assertRedirect("/competition/games/{$gameId}");
        $roundId = (int) DB::table('rounds')->where('game_id', $gameId)->value('id');
        $this->post("/competition/games/{$gameId}/rounds/{$roundId}/scores", ['scores' => [$this->alice => 12, $this->bob => 5]])
            ->assertRedirect("/competition/games/{$gameId}");
        $this->post("/competition/games/{$gameId}/complete")->assertRedirect('/competition/dashboard');

        $this->assertSame('completed', DB::table('games')->where('id', $gameId)->value('status'));
        $this->assertSame(1, (int) DB::table('game_players')->where(['game_id' => $gameId, 'player_id' => $this->alice])->value('rank'));

        $page = $this->actingAs($this->organiser)->get("/spaces/{$this->spaceId}/competitions/{$competitionId}");
        $page->assertOk()->assertSeeInOrder(['Alice', 'Bob']);
    }

    public function test_referee_offline_queue_syncs_once_and_waits_during_pause(): void
    {
        [$competitionId, $password] = $this->competition();
        $token = $this->postJson('/api/referee/login', ['competition_id' => $competitionId, 'session_number' => 1, 'password' => $password])
            ->assertOk()->json('token');
        $headers = ['Authorization' => 'Bearer ' . $token];

        $actions = [
            ['key' => 'arb-game-000001', 'method' => 'POST', 'path' => '/api/referee/games', 'body' => ['game_type_id' => $this->typeId, 'player_ids' => [$this->alice, $this->bob]], 'produces' => ['ref' => 'L1', 'field' => 'game.id']],
            ['key' => 'arb-round-00001', 'method' => 'POST', 'path' => '/api/referee/games/{{L1}}/rounds', 'produces' => ['ref' => 'L2', 'field' => 'round.id']],
            ['key' => 'arb-scores-0001', 'method' => 'POST', 'path' => '/api/referee/games/{{L1}}/rounds/{{L2}}/scores', 'body' => ['scores' => [$this->alice => 9, $this->bob => 4], 'next_round' => true], 'produces' => ['ref' => 'L3', 'field' => 'next_round.id']],
        ];
        $response = $this->postJson('/api/sync', ['actions' => $actions], $headers)->assertOk()->assertJsonPath('stopped', false);
        $gameId = (int) $response->json('refs.L1');
        $this->assertGreaterThan(0, (int) $response->json('refs.L3'));

        // Renvoi de la même file (réponse perdue) : aucune partie ni manche en double.
        $this->postJson('/api/sync', ['actions' => $actions], $headers)->assertOk();
        $this->assertSame(1, DB::table('games')->where('competition_id', $competitionId)->count());
        $this->assertSame(2, DB::table('rounds')->where('game_id', $gameId)->count());

        // Session en pause : erreur passagère, la synchronisation s'arrête et l'action reste à rejouer.
        $this->postJson('/api/referee/session/pause', ['minutes' => 5], $headers)->assertOk();
        $paused = $this->postJson('/api/sync', ['actions' => [
            ['key' => 'arb-complete-01', 'method' => 'POST', 'path' => "/api/referee/games/{$gameId}/complete"],
        ]], $headers);
        $paused->assertOk()->assertJsonPath('stopped', true)->assertJsonPath('results.0.status', 403);
        $this->assertSame('in_progress', DB::table('games')->where('id', $gameId)->value('status'));
    }

    public function test_api_save_and_next_round_in_one_call(): void
    {
        [$competitionId, $password] = $this->competition();
        $token = $this->postJson('/api/referee/login', ['competition_id' => $competitionId, 'session_number' => 1, 'password' => $password])
            ->assertOk()->json('token');
        $headers = ['Authorization' => 'Bearer ' . $token];

        $gameId = $this->postJson('/api/referee/games', ['game_type_id' => $this->typeId, 'player_ids' => [$this->alice, $this->bob]], $headers)
            ->assertSuccessful()->json('game.id');
        $roundId = $this->postJson("/api/referee/games/{$gameId}/rounds", [], $headers)->assertCreated()->json('round.id');

        $next = $this->postJson("/api/referee/games/{$gameId}/rounds/{$roundId}/scores", ['scores' => [$this->alice => 7, $this->bob => 2], 'next_round' => true], $headers)
            ->assertOk()->assertJsonCount(2, 'scores')->json('next_round');
        $this->assertSame(2, $next['round_number']);
        $this->assertSame('completed', DB::table('rounds')->where('id', $roundId)->value('status'));
        $this->assertSame('in_progress', DB::table('rounds')->where('id', $next['id'])->value('status'));
        $this->getJson('/api/referee/dashboard', $headers)->assertOk()
            ->assertJsonPath('games.0.active_round.round_number', 2)
            ->assertJsonPath('games.0.leader.name', 'Alice');

        // Sans next_round : la manche est terminée, aucune autre n'est ouverte.
        $this->postJson("/api/referee/games/{$gameId}/rounds/{$next['id']}/scores", ['scores' => [$this->alice => 1, $this->bob => 4]], $headers)
            ->assertOk()->assertJsonPath('next_round', null);
        $this->assertSame(2, DB::table('rounds')->where('game_id', $gameId)->count());
    }

    public function test_save_and_next_round_chains_a_new_round(): void
    {
        [$competitionId, $password] = $this->competition();
        $this->refereeLogin($competitionId, $password);
        $this->post('/competition/games/create', ['game_type_id' => $this->typeId, 'player_ids' => [$this->alice, $this->bob]]);
        $gameId = (int) DB::table('games')->where('competition_id', $competitionId)->value('id');
        $this->post("/competition/games/{$gameId}/rounds/create");
        $roundId = (int) DB::table('rounds')->where('game_id', $gameId)->value('id');

        $page = $this->get("/competition/games/{$gameId}")->assertOk();
        $page->assertSee('name="next_round"', false)->assertSee('inputmode="decimal"', false)->assertSee("id=\"round-{$roundId}\"", false);

        $response = $this->post("/competition/games/{$gameId}/rounds/{$roundId}/scores", ['scores' => [$this->alice => 3, $this->bob => -2], 'next_round' => '1']);
        $nextId = (int) DB::table('rounds')->where('game_id', $gameId)->where('id', '!=', $roundId)->value('id');
        $this->assertGreaterThan(0, $nextId);
        $response->assertRedirect("/competition/games/{$gameId}#round-{$nextId}");
        $this->assertSame('completed', DB::table('rounds')->where('id', $roundId)->value('status'));
        $this->assertNotSame('completed', DB::table('rounds')->where('id', $nextId)->value('status'));
    }

    public function test_referee_cannot_reach_another_sessions_game(): void
    {
        [$competitionId, $password] = $this->competition();
        $foreignGame = DB::table('games')->insertGetId([
            'space_id' => $this->spaceId, 'game_type_id' => $this->typeId, 'status' => 'in_progress', 'created_by' => $this->organiser->id,
        ]);

        $this->refereeLogin($competitionId, $password);
        $this->get("/competition/games/{$foreignGame}")->assertRedirect('/competition/dashboard');
        $this->post("/competition/games/{$foreignGame}/rounds/create")->assertRedirect('/competition/dashboard');
        $this->assertSame(0, DB::table('rounds')->where('game_id', $foreignGame)->count());
    }

    public function test_wrong_password_is_refused_and_logged(): void
    {
        [$competitionId] = $this->competition();

        $this->post('/competition/login', ['competition_id' => $competitionId, 'session_number' => 1, 'password' => 'mauvais'])
            ->assertRedirect();
        $this->get('/competition/dashboard')->assertRedirect('/competition/login');
        $this->assertSame(1, DB::table('session_login_attempts')->count());
    }

    public function test_closed_session_logs_the_referee_out(): void
    {
        [$competitionId, $password] = $this->competition();
        $this->refereeLogin($competitionId, $password);

        $this->post('/competition/session/close')->assertRedirect('/competition/login');
        $this->get('/competition/dashboard')->assertRedirect('/competition/login');
        $this->assertNotNull(DB::table('competition_sessions')->where('competition_id', $competitionId)->value('closed_at'));

        $this->post('/competition/login', ['competition_id' => $competitionId, 'session_number' => 1, 'password' => $password]);
        $this->get('/competition/dashboard')->assertRedirect('/competition/login');
    }

    public function test_only_staff_organises(): void
    {
        $member = $this->createUser(['username' => 'membre']);
        DB::table('space_members')->insert(['space_id' => $this->spaceId, 'user_id' => $member->id, 'role' => 'admin']);

        $this->actingAs($member)->post("/spaces/{$this->spaceId}/competitions/create", ['name' => 'Pirate'])->assertRedirect('/');
        $this->assertSame(0, DB::table('competitions')->count());
    }
}
