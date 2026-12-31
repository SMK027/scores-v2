<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Services\Badges;
use App\Services\PlayerStats;
use App\Services\SpaceRecords;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Records d'espace et badges de compte.
 */
class RecordsAndBadgesTest extends TestCase
{
    use RefreshDatabase;

    private User $alice;
    private int $spaceId;
    /** @var array<string, int> */
    private array $players = [];
    /** @var array<string, int> */
    private array $types = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->alice = $this->createUser(['username' => 'alice']);
        $this->spaceId = DB::table('spaces')->insertGetId(['name' => 'Club', 'created_by' => $this->alice->id]);
        DB::table('space_members')->insert(['space_id' => $this->spaceId, 'user_id' => $this->alice->id, 'role' => 'admin']);
        $this->players['Alice'] = DB::table('players')->insertGetId(['space_id' => $this->spaceId, 'name' => 'Alice', 'user_id' => $this->alice->id]);
        $this->players['Bob'] = DB::table('players')->insertGetId(['space_id' => $this->spaceId, 'name' => 'Bob']);
        $this->types['Belote'] = DB::table('game_types')->insertGetId(['space_id' => $this->spaceId, 'name' => 'Belote', 'win_condition' => 'highest_score']);
        $this->types['Golf'] = DB::table('game_types')->insertGetId(['space_id' => $this->spaceId, 'name' => 'Golf', 'win_condition' => 'lowest_score']);

        // Belote : Alice gagne 3 parties d'affilée puis Bob une. Golf : Bob gagne (score le plus bas).
        $this->game('Belote', 1, ['Alice' => 120, 'Bob' => 80]);
        $this->game('Belote', 2, ['Alice' => 200, 'Bob' => 90]);
        $this->game('Belote', 3, ['Alice' => 150, 'Bob' => 140]);
        $this->game('Belote', 4, ['Alice' => 60, 'Bob' => 300]);
        $this->game('Golf', 5, ['Alice' => 40, 'Bob' => 31]);
        PlayerStats::rebuildSpace($this->spaceId);
    }

    /** Une partie d'une manche ; plus $order est grand, plus elle est récente. */
    private function game(string $type, int $order, array $scores): void
    {
        $at = now()->subDays(10 - $order);
        $gameId = DB::table('games')->insertGetId([
            'space_id' => $this->spaceId, 'game_type_id' => $this->types[$type], 'status' => 'completed',
            'created_by' => $this->alice->id, 'started_at' => $at->copy()->subHour(), 'ended_at' => $at,
        ]);
        $roundId = DB::table('rounds')->insertGetId(['game_id' => $gameId, 'round_number' => 1, 'status' => 'completed', 'started_at' => $at->copy()->subHour(), 'ended_at' => $at]);
        $best = $type === 'Golf' ? min($scores) : max($scores);
        foreach ($scores as $name => $score) {
            DB::table('round_scores')->insert(['round_id' => $roundId, 'player_id' => $this->players[$name], 'score' => $score]);
            DB::table('game_players')->insert(['game_id' => $gameId, 'player_id' => $this->players[$name], 'total_score' => $score, 'is_winner' => $score === $best ? 1 : 0]);
        }
    }

    public function test_space_records(): void
    {
        $records = (new SpaceRecords())->forSpace($this->spaceId);
        $byType = collect($records['by_type'])->keyBy('name');

        $this->assertSame(['Belote', 'Golf'], $byType->keys()->all());
        $this->assertSame(4, $byType['Belote']['games']);
        $this->assertSame('Bob', $byType['Belote']['best_round']['player']);
        $this->assertSame(300.0, $byType['Belote']['best_round']['value']);
        $this->assertSame('Bob', $byType['Golf']['best_game']['player'], 'Golf : le score le plus bas est le meilleur.');
        $this->assertSame(31.0, $byType['Golf']['best_game']['value']);
        $this->assertSame(['player' => 'Alice', 'player_id' => $this->players['Alice'], 'value' => 3], $byType['Belote']['most_wins']);
        $this->assertSame(3, $byType['Belote']['longest_streak']['value']);
        $this->assertSame('Alice', $records['space']['longest_streak']['player']);
        $this->assertSame(['player' => 'Alice', 'player_id' => $this->players['Alice'], 'value' => 5], $records['space']['most_games']);

        $recent = (new SpaceRecords())->forSpace($this->spaceId, now()->subDays(6)->format('Y-m-d H:i:s'));
        $this->assertSame(['Belote', 'Golf'], array_column($recent['by_type'], 'name'));
        $this->assertSame(1, $recent['by_type'][0]['games'], 'Bornes de dates (saisons) appliquées.');

        $this->actingAs($this->alice)->get('/spaces/' . $this->spaceId . '/records')->assertOk()->assertSee('Records')->assertSee('Golf');
        $this->actingAs($this->alice)->getJson('/spaces/' . $this->spaceId . '/stats')->assertOk();
    }

    public function test_user_badges(): void
    {
        $result = (new Badges())->forUser((int) $this->alice->id);
        $this->assertSame(['games' => 5, 'wins' => 3, 'rounds' => 3, 'streak' => 3, 'types' => 2, 'months' => $result['metrics']['months']], $result['metrics']);
        $badges = collect($result['badges'])->keyBy('key');
        $this->assertSame('bronze', $badges['streak']['tier']);
        $this->assertSame(5, $badges['streak']['next']);
        $this->assertNull($badges['games']['tier']);
        $this->assertSame(10, $badges['games']['next']);

        $this->actingAs($this->alice)->get('/profile')->assertOk()->assertSee('Badges')->assertSee('Inarrêtable');
        $this->get('/profile/alice')->assertOk()->assertSee('Badges');
    }
}
