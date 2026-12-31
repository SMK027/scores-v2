<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Game;
use App\Models\GameType;
use App\Models\Round;
use App\Services\PlayerStats;
use App\Services\RoundService;
use App\Services\RoundTally;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Agrégats player_day_stats tenus à jour par les chemins d'écriture de l'application :
 * après chaque opération, la table doit être identique à une reconstruction complète.
 */
class PlayerStatsTest extends TestCase
{
    use RefreshDatabase;

    private RoundService $service;
    private int $spaceId;
    private int $typeId;
    private int $gameId;
    private int $alice;
    private int $bob;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new RoundService();
        $user = $this->createUser(['username' => 'orga']);
        $this->spaceId = DB::table('spaces')->insertGetId(['name' => 'Club', 'created_by' => $user->id]);
        $this->alice = DB::table('players')->insertGetId(['space_id' => $this->spaceId, 'name' => 'Alice']);
        $this->bob = DB::table('players')->insertGetId(['space_id' => $this->spaceId, 'name' => 'Bob']);
        $this->typeId = DB::table('game_types')->insertGetId(['space_id' => $this->spaceId, 'name' => 'Belote', 'win_condition' => 'highest_score']);
        $this->gameId = DB::table('games')->insertGetId([
            'space_id' => $this->spaceId, 'game_type_id' => $this->typeId, 'status' => 'in_progress', 'created_by' => $user->id,
        ]);
        DB::table('game_players')->insert([
            ['game_id' => $this->gameId, 'player_id' => $this->alice],
            ['game_id' => $this->gameId, 'player_id' => $this->bob],
        ]);
    }

    /** @return list<array<string, mixed>> */
    private function snapshot(): array
    {
        return DB::table('player_day_stats')->orderBy('space_id')->orderBy('day')->orderBy('player_id')
            ->get()->map(fn ($r) => (array) $r)->all();
    }

    private function assertInSync(): void
    {
        PlayerStats::flush();
        $incremental = $this->snapshot();
        PlayerStats::rebuildSpace($this->spaceId);
        $this->assertSame($this->snapshot(), $incremental);
    }

    private function playRound(int $aliceScore, int $bobScore): int
    {
        $game = (new Game())->findWithDetails($this->gameId);
        $roundId = $this->service->create($game);
        $this->service->saveScores($game, (new Round())->findRow($roundId), [$this->alice => $aliceScore, $this->bob => $bobScore]);

        return $roundId;
    }

    public function test_score_entry_correction_and_deletion_keep_aggregates_in_sync(): void
    {
        $first = $this->playRound(10, 5);
        $this->playRound(3, 8);
        $this->assertInSync();
        $this->assertSame(
            ['played' => [$this->alice => 2, $this->bob => 2], 'won' => [$this->alice => 1, $this->bob => 1]],
            RoundTally::count('space_id', $this->spaceId),
        );

        // Correction d'une manche terminée : Bob la gagne désormais.
        $game = (new Game())->findWithDetails($this->gameId);
        $this->service->saveScores($game, (new Round())->findRow($first), [$this->alice => 1, $this->bob => 9]);
        $this->assertInSync();
        $this->assertSame([$this->bob => 2], RoundTally::count('space_id', $this->spaceId)['won']);

        $this->service->delete((new Round())->findRow($first));
        $this->assertInSync();
        $this->assertSame([$this->alice => 1, $this->bob => 1], RoundTally::count('space_id', $this->spaceId)['played']);
    }

    public function test_win_condition_change_and_game_deletion_keep_aggregates_in_sync(): void
    {
        $this->playRound(10, 5);
        $this->assertInSync();

        (new GameType())->updateRow($this->typeId, ['win_condition' => 'lowest_score']);
        $this->assertInSync();
        $this->assertSame([$this->bob => 1], RoundTally::count('space_id', $this->spaceId)['won']);

        (new Game())->deleteRow($this->gameId);
        $this->assertInSync();
        $this->assertSame([], RoundTally::count('space_id', $this->spaceId)['played']);
    }

    public function test_rebuild_command_and_space_deletion(): void
    {
        $this->playRound(10, 5);
        DB::table('player_day_stats')->delete();

        $this->artisan('scores:rebuild-player-stats')->assertSuccessful();
        $this->assertSame(1, DB::table('player_day_stats')->where('player_id', $this->alice)->value('won'));

        DB::table('spaces')->where('id', $this->spaceId)->delete();
        $this->assertSame(0, DB::table('player_day_stats')->count());
    }
}
