<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Services\PlayerStats;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Saisons d'un espace : gestion, chevauchements, classement et filtres par saison.
 */
class SeasonTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;
    private User $member;
    private int $spaceId;
    /** @var array<string, int> */
    private array $players = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->manager = $this->createUser(['username' => 'gestion']);
        $this->member = $this->createUser(['username' => 'membre']);
        $this->spaceId = DB::table('spaces')->insertGetId(['name' => 'Club', 'created_by' => $this->manager->id]);
        DB::table('space_members')->insert([
            ['space_id' => $this->spaceId, 'user_id' => $this->manager->id, 'role' => 'admin'],
            ['space_id' => $this->spaceId, 'user_id' => $this->member->id, 'role' => 'member'],
        ]);
        $this->players['Alice'] = DB::table('players')->insertGetId(['space_id' => $this->spaceId, 'name' => 'Alice']);
        $this->players['Bob'] = DB::table('players')->insertGetId(['space_id' => $this->spaceId, 'name' => 'Bob']);
        $typeId = DB::table('game_types')->insertGetId(['space_id' => $this->spaceId, 'name' => 'Belote', 'win_condition' => 'highest_score']);

        // 2025 : Bob gagne deux manches. 2026 : Alice en gagne une.
        foreach ([['2025-03-01', 'Bob'], ['2025-06-01', 'Bob'], ['2026-02-01', 'Alice']] as [$day, $winner]) {
            $gameId = DB::table('games')->insertGetId(['space_id' => $this->spaceId, 'game_type_id' => $typeId, 'status' => 'completed', 'created_by' => $this->manager->id, 'ended_at' => $day . ' 20:00:00']);
            $roundId = DB::table('rounds')->insertGetId(['game_id' => $gameId, 'round_number' => 1, 'status' => 'completed', 'started_at' => $day . ' 19:00:00', 'ended_at' => $day . ' 20:00:00']);
            foreach ($this->players as $name => $pid) {
                DB::table('round_scores')->insert(['round_id' => $roundId, 'player_id' => $pid, 'score' => $name === $winner ? 10 : 1]);
                DB::table('game_players')->insert(['game_id' => $gameId, 'player_id' => $pid, 'total_score' => $name === $winner ? 10 : 1, 'is_winner' => $name === $winner ? 1 : 0]);
            }
        }
        PlayerStats::rebuildSpace($this->spaceId);
    }

    private function create(string $name, string $from, string $to): \Illuminate\Testing\TestResponse
    {
        return $this->actingAs($this->manager)->post("/spaces/{$this->spaceId}/seasons/create", ['name' => $name, 'starts_on' => $from, 'ends_on' => $to]);
    }

    public function test_manager_creates_seasons_without_overlap(): void
    {
        $this->create('Saison 2025', '2025-01-01', '2025-12-31')->assertRedirect();
        $this->assertSame(1, DB::table('seasons')->count());

        $this->create('Chevauche', '2025-12-01', '2026-03-31')->assertRedirect("/spaces/{$this->spaceId}/seasons/create");
        $this->create('À l\'envers', '2026-05-01', '2026-04-01')->assertRedirect();
        $this->assertSame(1, DB::table('seasons')->count());

        $this->actingAs($this->member)->post("/spaces/{$this->spaceId}/seasons/create", ['name' => 'X', 'starts_on' => '2027-01-01', 'ends_on' => '2027-12-31'])->assertRedirect("/spaces/{$this->spaceId}/seasons");
        $this->assertSame(1, DB::table('seasons')->count(), 'Un simple membre ne gère pas les saisons.');

        $outsider = $this->createUser();
        $this->actingAs($outsider)->get("/spaces/{$this->spaceId}/seasons")->assertRedirect();
    }

    public function test_standings_and_filters_follow_the_season(): void
    {
        $this->create('Saison 2025', '2025-01-01', '2025-12-31');
        $this->create('Saison 2026', '2026-01-01', '2026-12-31');
        $s2025 = (int) DB::table('seasons')->where('name', 'Saison 2025')->value('id');
        $s2026 = (int) DB::table('seasons')->where('name', 'Saison 2026')->value('id');

        $this->actingAs($this->member)->get("/spaces/{$this->spaceId}/seasons")->assertOk()
            ->assertSeeInOrder(['Saison 2026', 'Alice', 'Saison 2025', 'Bob']);

        $standings = $this->actingAs($this->member)->get("/spaces/{$this->spaceId}/seasons/{$s2025}")->assertOk()->viewData('standings');
        $this->assertSame(['Bob', 'Alice'], array_column($standings, 'name'));
        $this->assertSame([2, 0], array_column($standings, 'rounds_won'));

        $players = collect($this->actingAs($this->member)->get("/spaces/{$this->spaceId}/players?season={$s2026}")->assertOk()->viewData('players'))->keyBy('name');
        $this->assertSame(1, $players['Alice']['rounds_won']);
        $this->assertSame(0, $players['Bob']['rounds_won']);
        $this->assertSame(1, $players['Bob']['rounds_played']);

        $this->actingAs($this->member)->get("/spaces/{$this->spaceId}/stats?season={$s2025}")->assertOk()->assertSee('Saison <strong>Saison 2025</strong>', false);
        $records = $this->actingAs($this->member)->get("/spaces/{$this->spaceId}/records?season={$s2026}")->assertOk()->viewData('records');
        $this->assertSame('Alice', $records['space']['most_wins']['player']);
    }

    public function test_edit_and_delete(): void
    {
        $this->create('Saison 2025', '2025-01-01', '2025-12-31');
        $id = (int) DB::table('seasons')->value('id');

        $this->actingAs($this->manager)->post("/spaces/{$this->spaceId}/seasons/{$id}/edit", ['name' => 'Première', 'starts_on' => '2025-01-01', 'ends_on' => '2025-06-30'])
            ->assertRedirect("/spaces/{$this->spaceId}/seasons/{$id}");
        $this->assertSame('Première', DB::table('seasons')->value('name'));

        $this->actingAs($this->manager)->post("/spaces/{$this->spaceId}/seasons/{$id}/delete")->assertRedirect("/spaces/{$this->spaceId}/seasons");
        $this->assertSame(0, DB::table('seasons')->count());
        $this->assertSame(3, DB::table('games')->where('space_id', $this->spaceId)->count(), 'Les parties restent.');
    }
}
