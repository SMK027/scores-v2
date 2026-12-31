<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Services\GlobalLeaderboard;
use App\Services\SpaceStatistics;
use App\Services\WinRateCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use App\Models\GameType;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Statistiques d'espace, taux de victoire global, classement et calendrier du profil.
 */
class StatisticsTest extends TestCase
{
    use RefreshDatabase;

    private User $alice;
    private int $spaceId;
    private int $gameId;
    /** @var array<string, int> */
    private array $players = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->alice = $this->createUser(['username' => 'alice']);
        $this->spaceId = DB::table('spaces')->insertGetId(['name' => 'Club', 'created_by' => $this->alice->id]);
        DB::table('space_members')->insert(['space_id' => $this->spaceId, 'user_id' => $this->alice->id, 'role' => 'admin']);

        $this->players['Alice'] = DB::table('players')->insertGetId(['space_id' => $this->spaceId, 'name' => 'Alice', 'user_id' => $this->alice->id]);
        $this->players['Bob'] = DB::table('players')->insertGetId(['space_id' => $this->spaceId, 'name' => 'Bob']);
        $this->players['Chloé'] = DB::table('players')->insertGetId(['space_id' => $this->spaceId, 'name' => 'Chloé']);

        $gameTypeId = DB::table('game_types')->insertGetId(['space_id' => $this->spaceId, 'name' => 'Belote', 'win_condition' => 'highest_score']);
        $this->gameId = DB::table('games')->insertGetId([
            'space_id' => $this->spaceId, 'game_type_id' => $gameTypeId, 'status' => 'completed',
            'created_by' => $this->alice->id, 'started_at' => now()->subHour(), 'ended_at' => now(),
        ]);
        foreach ($this->players as $playerId) {
            DB::table('game_players')->insert(['game_id' => $this->gameId, 'player_id' => $playerId]);
        }

        // Manche 1 : Alice gagne. Manche 2 : Bob et Chloé ex-aequo. Manche 3 en cours : ignorée.
        $this->round(1, 'completed', ['Alice' => 10, 'Bob' => 5, 'Chloé' => 2]);
        $this->round(2, 'completed', ['Alice' => 3, 'Bob' => 8, 'Chloé' => 8]);
        $this->round(3, 'in_progress', ['Alice' => 50, 'Bob' => 0, 'Chloé' => 0]);
        (new \App\Models\Game())->recalculateTotals($this->gameId);
        // Données insérées en SQL brut : agrégats player_day_stats construits explicitement.
        \App\Services\PlayerStats::rebuildSpace($this->spaceId);
    }

    private function round(int $number, string $status, array $scores): void
    {
        $roundId = DB::table('rounds')->insertGetId([
            'game_id' => $this->gameId, 'round_number' => $number, 'status' => $status,
            'started_at' => now()->subMinutes(30), 'ended_at' => $status === 'completed' ? now()->subMinutes(10) : null,
        ]);
        foreach ($scores as $name => $score) {
            DB::table('round_scores')->insert(['round_id' => $roundId, 'player_id' => $this->players[$name], 'score' => $score]);
        }
    }

    public function test_game_totals_and_ranks_are_recalculated(): void
    {
        $rows = DB::table('game_players')->where('game_id', $this->gameId)->pluck('rank', 'player_id');
        // Totaux : Alice 63, Bob 13, Chloé 10 (toutes les manches saisies comptent)
        $this->assertSame(1, (int) $rows[$this->players['Alice']]);
        $this->assertSame(2, (int) $rows[$this->players['Bob']]);
        $this->assertSame(3, (int) $rows[$this->players['Chloé']]);
        $this->assertSame(1, DB::table('game_players')->where(['game_id' => $this->gameId, 'is_winner' => 1])->count());
    }

    public function test_space_statistics_count_completed_rounds_with_ties(): void
    {
        $performance = collect((new SpaceStatistics())->roundPerformance($this->spaceId))->keyBy('name');

        foreach (['Alice', 'Bob', 'Chloé'] as $name) {
            $this->assertSame(2, $performance[$name]['rounds_played'], $name);
            $this->assertSame(1, $performance[$name]['rounds_won'], $name . ' (ex-aequo inclus)');
            $this->assertSame(50.0, $performance[$name]['win_rate'], $name);
        }
    }

    public function test_stats_page_renders(): void
    {
        $this->actingAs($this->alice)->get("/spaces/{$this->spaceId}/stats")->assertOk()->assertSee('Alice')->assertSee('Belote');
    }

    public function test_user_win_rate_and_breakdown(): void
    {
        $stats = (new WinRateCalculator())->forUser($this->alice->id);

        $this->assertSame(2, $stats['rounds_played']);
        $this->assertSame(1, $stats['rounds_won']);
        $this->assertSame(50.0, $stats['win_rate']);
        $this->assertSame('Club', $stats['breakdown'][0]['space_name']);

        $this->actingAs($this->alice)->get('/profile')->assertOk()->assertSee('50');
    }

    public function test_leaderboard_applies_criteria(): void
    {
        $service = new GlobalLeaderboard();
        $this->assertSame([], $service->rows(null, null), 'Par défaut il faut 5 manches et 2 espaces.');

        DB::table('leaderboard_config')->update(['setting_value' => '1']);
        $rows = $service->rows(null, null);
        $this->assertCount(1, $rows);
        $this->assertSame('alice', $rows[0]['username']);
        $this->assertSame(1, $rows[0]['rank']);

        $this->actingAs($this->alice)->get('/leaderboard')->assertOk()->assertSee('alice');
        $this->actingAs($this->alice)->getJson('/leaderboard?period=7d')->assertOk();
    }

    public function test_profile_calendar_and_history(): void
    {
        $this->actingAs($this->alice);

        $events = $this->getJson('/profile/calendar/events?start=' . now()->subDay()->toDateString() . '&end=' . now()->addDay()->toDateString())
            ->assertOk()
            ->json();
        $this->assertCount(1, $events);
        $this->assertSame((string) $this->gameId, $events[0]['id']);
        $this->assertTrue($events[0]['extendedProps']['is_winner']);

        $this->get('/profile/calendar?period=all')->assertOk()->assertSee('Belote');
    }

    public function test_stats_by_game_type_include_global_types_played_in_space_only(): void
    {
        $globalId = DB::table('game_types')->insertGetId(['space_id' => null, 'is_global' => 1, 'name' => 'Morpion', 'win_condition' => 'highest_score']);
        DB::table('game_types')->insert(['space_id' => null, 'is_global' => 1, 'name' => 'Échecs', 'win_condition' => 'highest_score']);
        $otherSpace = DB::table('spaces')->insertGetId(['name' => 'Autre', 'created_by' => $this->alice->id]);
        DB::table('games')->insert([
            ['space_id' => $this->spaceId, 'game_type_id' => $globalId, 'status' => 'completed', 'created_by' => $this->alice->id],
            ['space_id' => $this->spaceId, 'game_type_id' => $globalId, 'status' => 'in_progress', 'created_by' => $this->alice->id],
            ['space_id' => $otherSpace, 'game_type_id' => $globalId, 'status' => 'completed', 'created_by' => $this->alice->id],
        ]);

        $rows = array_column((new SpaceStatistics())->statsByGameType($this->spaceId), null, 'name');

        $this->assertArrayHasKey('Belote', $rows);           // type propre à l'espace
        $this->assertArrayNotHasKey('Échecs', $rows);        // global jamais joué ici
        $this->assertSame(2, (int) $rows['Morpion']['total_games']);      // parties de l'autre espace exclues
        $this->assertSame(1, (int) $rows['Morpion']['completed_games']);
    }

    public function test_game_type_counters_only_include_games_of_the_space(): void
    {
        $globalId = DB::table('game_types')->insertGetId(['space_id' => null, 'is_global' => 1, 'name' => 'Morpion', 'win_condition' => 'highest_score']);
        $otherSpace = DB::table('spaces')->insertGetId(['name' => 'Autre', 'created_by' => $this->alice->id]);
        DB::table('games')->insert([
            ['space_id' => $this->spaceId, 'game_type_id' => $globalId, 'status' => 'completed', 'created_by' => $this->alice->id],
            ['space_id' => $otherSpace, 'game_type_id' => $globalId, 'status' => 'completed', 'created_by' => $this->alice->id],
            ['space_id' => $otherSpace, 'game_type_id' => $globalId, 'status' => 'completed', 'created_by' => $this->alice->id],
        ]);

        $rows = array_column((new GameType())->findBySpace($this->spaceId), null, 'name');

        $this->assertSame(1, (int) $rows['Morpion']['game_count']);
        $this->assertSame(1, (int) $rows['Belote']['game_count']);
    }

    public function test_profile_global_stats_match_win_rate_calculator(): void
    {
        $expected = (new WinRateCalculator())->forUser($this->alice->id);
        $stats = (new User())->getGlobalStats($this->alice->id);

        $this->assertSame($expected['rounds_played'], $stats['total_rounds']);
        $this->assertSame($expected['rounds_won'], $stats['rounds_won']);
        $this->assertSame($expected['win_rate'], $stats['win_rate']);
        $this->assertSame(1, $stats['total_spaces']);
    }
}
