<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\CompetitionSession;
use App\Models\User;
use App\Services\Jwt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Contrat JSON de l'API consommée par l'application mobile : forme des réponses
 * (clés lues par l'application) sur le parcours partie → manches → scores et
 * sur le parcours d'arbitrage.
 */
class ApiContractTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private array $headers;
    private int $spaceId;
    private int $typeId;
    private array $playerIds;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->createUser(['username' => 'mobile']);
        $this->headers = ['Authorization' => 'Bearer ' . Jwt::encode(['user_id' => $this->user->id])];
        $this->spaceId = DB::table('spaces')->insertGetId(['name' => 'Club', 'created_by' => $this->user->id]);
        DB::table('space_members')->insert(['space_id' => $this->spaceId, 'user_id' => $this->user->id, 'role' => 'admin']);
        $this->typeId = DB::table('game_types')->insertGetId(['space_id' => $this->spaceId, 'name' => 'Belote', 'win_condition' => 'highest_score']);
        $this->playerIds = [
            DB::table('players')->insertGetId(['space_id' => $this->spaceId, 'name' => 'Alice', 'user_id' => $this->user->id]),
            DB::table('players')->insertGetId(['space_id' => $this->spaceId, 'name' => 'Bob']),
        ];
    }

    public function test_auth_contract(): void
    {
        $this->postJson('/api/login', ['email' => $this->user->email, 'password' => 'Secret!Passw0rd'])
            ->assertOk()
            ->assertJsonStructure(['success', 'token', 'user' => ['id', 'username', 'email', 'global_role', 'avatar', 'bio']]);

        $this->getJson('/api/me', $this->headers)
            ->assertOk()
            ->assertJsonStructure(['success', 'user' => ['id', 'username', 'email', 'global_role', 'avatar', 'bio', 'created_at']]);

        $this->postJson('/api/login', ['email' => $this->user->email, 'password' => 'mauvais'])
            ->assertJsonPath('success', false)
            ->assertJsonStructure(['success', 'message']);
    }

    public function test_space_contract(): void
    {
        $this->getJson('/api/spaces', $this->headers)
            ->assertOk()
            ->assertJsonStructure(['success', 'spaces' => [['id', 'name', 'description', 'color', 'user_role', 'member_count', 'games_count']], 'pending_invitations']);

        $this->getJson("/api/spaces/{$this->spaceId}", $this->headers)
            ->assertOk()
            ->assertJsonStructure([
                'success', 'role', 'recent_games', 'members',
                'space' => ['id', 'name', 'description', 'color', 'restrictions', 'member_count', 'game_count', 'player_count', 'game_type_count'],
                'stats' => ['member_count', 'player_count', 'game_type_count'],
            ]);

        $this->getJson("/api/spaces/{$this->spaceId}/players", $this->headers)
            ->assertOk()
            ->assertJsonStructure(['success', 'players' => [['id', 'space_id', 'name', 'user_id', 'linked_username']]]);
    }

    public function test_game_round_and_score_contract(): void
    {
        $gameId = (int) $this->postJson("/api/spaces/{$this->spaceId}/games", ['game_type_id' => $this->typeId, 'player_ids' => $this->playerIds], $this->headers)
            ->assertSuccessful()
            ->assertJsonPath('success', true)
            ->json('game.id');
        $this->assertGreaterThan(0, $gameId);

        $roundId = (int) $this->postJson("/api/spaces/{$this->spaceId}/games/{$gameId}/rounds", [], $this->headers)
            ->assertCreated()
            ->assertJsonStructure(['success', 'round' => ['id', 'game_id', 'round_number', 'status', 'started_at']])
            ->json('round.id');

        $this->postJson("/api/spaces/{$this->spaceId}/games/{$gameId}/rounds", [], $this->headers)
            ->assertStatus(400)
            ->assertJsonPath('success', false);

        $this->putJson("/api/spaces/{$this->spaceId}/games/{$gameId}/rounds/{$roundId}/status", ['status' => 'paused'], $this->headers)
            ->assertOk()
            ->assertJsonPath('round.status', 'paused');

        $this->putJson("/api/spaces/{$this->spaceId}/games/{$gameId}/rounds/{$roundId}/scores", [
            'scores' => [$this->playerIds[0] => 10, $this->playerIds[1] => 4],
        ], $this->headers)
            ->assertOk()
            ->assertJsonStructure(['success', 'message']);

        $this->getJson("/api/spaces/{$this->spaceId}/games/{$gameId}", $this->headers)
            ->assertOk()
            ->assertJsonStructure([
                'success', 'total_play_seconds', 'comments', 'can_comment',
                'game' => ['id', 'space_id', 'status', 'game_type_name', 'win_condition', 'started_at'],
                'players' => [['id', 'player_id', 'player_name', 'total_score', 'rank', 'is_winner']],
                'rounds' => [['id', 'round_number', 'status', 'started_at', 'ended_at']],
                'round_scores' => [$roundId => [$this->playerIds[0]]],
                'round_durations' => [$roundId => ['raw', 'pause', 'play']],
            ])
            ->assertJsonPath('rounds.0.status', 'completed');

        $this->getJson("/api/spaces/{$this->spaceId}/games", $this->headers)
            ->assertOk()
            ->assertJsonStructure(['success', 'data' => [['id', 'status', 'game_type_name', 'win_condition', 'player_count']], 'total', 'page', 'perPage', 'lastPage']);

        $this->getJson("/api/spaces/{$this->spaceId}/stats", $this->headers)
            ->assertOk()
            ->assertJsonStructure([
                'success', 'top_players', 'stats_by_game_type', 'recent_completed',
                'overview' => ['total_games', 'completed_games', 'total_players', 'total_game_types'],
            ]);

        $this->getJson('/api/profile/stats', $this->headers)
            ->assertOk()
            ->assertJsonStructure(['success', 'stats' => ['total_rounds', 'rounds_won', 'win_rate', 'total_spaces']])
            ->assertJsonPath('stats.rounds_won', 1);

        $this->getJson('/api/leaderboard', $this->headers)
            ->assertOk()
            ->assertJsonStructure(['success', 'period', 'criteria' => ['min_rounds_played', 'min_spaces_played'], 'leaderboard', 'total']);
    }

    public function test_referee_contract(): void
    {
        $competitionId = DB::table('competitions')->insertGetId([
            'space_id' => $this->spaceId, 'name' => 'Coupe', 'status' => 'active',
            'starts_at' => now()->subHour(), 'ends_at' => now()->addDay(), 'created_by' => $this->user->id,
        ]);
        DB::table('competition_game_types')->insert(['competition_id' => $competitionId, 'game_type_id' => $this->typeId]);
        foreach ($this->playerIds as $playerId) {
            DB::table('competition_players')->insert(['competition_id' => $competitionId, 'player_id' => $playerId]);
        }
        DB::table('competition_sessions')->insert([
            'competition_id' => $competitionId, 'session_number' => 1, 'referee_name' => 'Arbitre',
            'password' => CompetitionSession::hashPassword('Arbitre123'), 'is_active' => 1,
        ]);

        $token = $this->postJson('/api/referee/login', ['competition_id' => $competitionId, 'session_number' => 1, 'password' => 'Arbitre123'])
            ->assertOk()
            ->assertJsonStructure(['success', 'token', 'session' => ['session_id', 'session_number', 'competition_id', 'competition_name', 'referee_name']])
            ->json('token');
        $referee = ['Authorization' => 'Bearer ' . $token];

        $this->getJson('/api/referee/dashboard', $referee)
            ->assertOk()
            ->assertJsonStructure(['success', 'session', 'games', 'game_types', 'players' => [['id', 'name', 'linked_username', 'is_restricted']]]);

        $gameId = (int) $this->postJson('/api/referee/games', ['game_type_id' => $this->typeId, 'player_ids' => $this->playerIds], $referee)
            ->assertCreated()
            ->assertJsonStructure(['success', 'game' => ['id', 'status', 'game_type_name']])
            ->json('game.id');

        $roundId = (int) $this->postJson("/api/referee/games/{$gameId}/rounds", [], $referee)
            ->assertCreated()
            ->assertJsonStructure(['success', 'round' => ['id', 'round_number', 'status', 'started_at', 'ended_at', 'scores']])
            ->json('round.id');

        $this->postJson("/api/referee/games/{$gameId}/rounds/{$roundId}/status", ['status' => 'in_progress'], $referee)
            ->assertStatus(422)
            ->assertJsonPath('message', 'Seule une manche en pause peut être reprise.');

        $this->postJson("/api/referee/games/{$gameId}/rounds/{$roundId}/scores", ['scores' => [$this->playerIds[0] => 3, $this->playerIds[1] => 8]], $referee)
            ->assertOk()
            ->assertJsonStructure(['success', 'scores' => [['player_id', 'score', 'won', 'rank']]]);

        $this->postJson("/api/referee/games/{$gameId}/complete", [], $referee)->assertOk()->assertJsonPath('success', true);
        $this->postJson("/api/referee/games/{$gameId}/complete", [], $referee)->assertStatus(422);

        $this->postJson('/api/referee/session/pause', ['minutes' => 60], $referee)->assertStatus(422);
        $this->postJson('/api/referee/session/pause', ['minutes' => 10], $referee)
            ->assertOk()
            ->assertJsonStructure(['success', 'message', 'pause_until']);

        $this->getJson("/api/spaces/{$this->spaceId}/competitions/{$competitionId}", $this->headers)
            ->assertOk()
            ->assertJsonStructure([
                'success',
                'competition' => ['id', 'space_id', 'name', 'status', 'starts_at', 'ends_at', 'session_count'],
                'participants' => [['player_id', 'name', 'rounds_played', 'rounds_won', 'win_rate']],
                'stats' => ['total_games', 'completed_games', 'total_rounds', 'total_play_seconds', 'avg_play_seconds_per_game', 'avg_rounds_per_competitor', 'avg_win_rate'],
            ])
            ->assertJsonPath('participants.0.name', 'Bob')
            ->assertJsonPath('stats.completed_games', 1);
    }
}
