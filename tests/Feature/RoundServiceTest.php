<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Game;
use App\Models\Round;
use App\Services\RoundService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Règles des manches partagées par l'espace, l'arbitrage et l'API.
 */
class RoundServiceTest extends TestCase
{
    use RefreshDatabase;

    private RoundService $service;
    private int $gameId;
    private int $alice;
    private int $bob;
    private int $outsider;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new RoundService();
        $user = $this->createUser(['username' => 'orga']);
        $spaceId = DB::table('spaces')->insertGetId(['name' => 'Club', 'created_by' => $user->id]);
        $otherSpace = DB::table('spaces')->insertGetId(['name' => 'Autre', 'created_by' => $user->id]);
        $this->alice = DB::table('players')->insertGetId(['space_id' => $spaceId, 'name' => 'Alice']);
        $this->bob = DB::table('players')->insertGetId(['space_id' => $spaceId, 'name' => 'Bob']);
        $this->outsider = DB::table('players')->insertGetId(['space_id' => $otherSpace, 'name' => 'Intrus']);
        $typeId = DB::table('game_types')->insertGetId(['space_id' => $spaceId, 'name' => 'Belote', 'win_condition' => 'highest_score']);
        $this->gameId = DB::table('games')->insertGetId([
            'space_id' => $spaceId, 'game_type_id' => $typeId, 'status' => 'in_progress', 'created_by' => $user->id,
        ]);
        DB::table('game_players')->insert([
            ['game_id' => $this->gameId, 'player_id' => $this->alice],
            ['game_id' => $this->gameId, 'player_id' => $this->bob],
        ]);
    }

    private function game(): array
    {
        return (new Game())->findWithDetails($this->gameId);
    }

    private function round(int $id): array
    {
        return (new Round())->findRow($id);
    }

    public function test_only_one_active_round_and_closed_game_is_refused(): void
    {
        $this->service->create($this->game());

        try {
            $this->service->create($this->game());
            $this->fail('Une seconde manche active a été acceptée.');
        } catch (\DomainException $e) {
            $this->assertStringContainsString('Terminez la manche en cours', $e->getMessage());
        }

        DB::table('games')->where('id', $this->gameId)->update(['status' => 'completed']);
        $this->expectException(\DomainException::class);
        $this->service->create($this->game());
    }

    public function test_pause_transitions_are_checked_and_logged(): void
    {
        $roundId = $this->service->create($this->game());

        $this->service->changeStatus($this->round($roundId), 'paused');
        $this->assertSame(1, DB::table('round_pauses')->where('round_id', $roundId)->whereNull('resumed_at')->count());

        try {
            $this->service->changeStatus($this->round($roundId), 'paused');
            $this->fail('Double pause acceptée.');
        } catch (\DomainException) {
        }
        $this->assertSame(1, DB::table('round_pauses')->where('round_id', $roundId)->count());

        $this->service->changeStatus($this->round($roundId), 'in_progress');
        $this->assertSame(0, DB::table('round_pauses')->where('round_id', $roundId)->whereNull('resumed_at')->count());

        $this->expectException(\DomainException::class);
        $this->service->changeStatus($this->round($roundId), 'bidon');
    }

    public function test_scores_complete_the_round_and_ignore_foreign_players(): void
    {
        $roundId = $this->service->create($this->game());
        $this->service->changeStatus($this->round($roundId), 'paused');

        $wasCompleted = $this->service->saveScores($this->game(), $this->round($roundId), [
            $this->alice => '12', $this->bob => 7, $this->outsider => 99,
        ]);

        $this->assertFalse($wasCompleted);
        $this->assertSame('completed', $this->round($roundId)['status']);
        $this->assertSame(0, DB::table('round_pauses')->where('round_id', $roundId)->whereNull('resumed_at')->count());
        $this->assertEqualsCanonicalizing([$this->alice, $this->bob], DB::table('round_scores')->where('round_id', $roundId)->pluck('player_id')->map(fn ($id) => (int) $id)->all());
        $this->assertSame(12.0, (float) DB::table('game_players')->where(['game_id' => $this->gameId, 'player_id' => $this->alice])->value('total_score'));

        $this->assertTrue($this->service->saveScores($this->game(), $this->round($roundId), [$this->alice => 1, $this->bob => 3]));
        $this->assertSame(1, (int) DB::table('game_players')->where(['game_id' => $this->gameId, 'player_id' => $this->bob])->value('rank'));
    }

    public function test_non_numeric_score_is_refused(): void
    {
        $roundId = $this->service->create($this->game());

        $this->expectException(\DomainException::class);
        $this->service->saveScores($this->game(), $this->round($roundId), [$this->alice => 'douze']);
    }

    public function test_delete_renumbers_and_recalculates(): void
    {
        $first = $this->service->create($this->game());
        $this->service->saveScores($this->game(), $this->round($first), [$this->alice => 10, $this->bob => 1]);
        $second = $this->service->create($this->game());
        $this->service->saveScores($this->game(), $this->round($second), [$this->alice => 1, $this->bob => 20]);

        $this->service->delete($this->round($first));

        $this->assertSame(1, (int) $this->round($second)['round_number']);
        $this->assertSame(1.0, (float) DB::table('game_players')->where(['game_id' => $this->gameId, 'player_id' => $this->alice])->value('total_score'));
    }

    public function test_complete_game_once(): void
    {
        $this->service->completeGame($this->game());
        $this->assertSame('completed', DB::table('games')->where('id', $this->gameId)->value('status'));

        $this->expectException(\DomainException::class);
        $this->service->completeGame($this->game());
    }
}
