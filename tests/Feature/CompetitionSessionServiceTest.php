<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Exceptions\RefereeActionException;
use App\Models\MemberCard;
use App\Services\CompetitionSessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Actions de session d'arbitrage partagées par l'interface web et l'API mobile.
 */
class CompetitionSessionServiceTest extends TestCase
{
    use RefreshDatabase;

    private CompetitionSessionService $service;
    private array $session;
    private int $typeId;
    private int $alice;
    private int $bob;
    private int $carol;

    protected function setUp(): void
    {
        parent::setUp();

        $this->service = new CompetitionSessionService();
        $organiser = $this->createUser(['username' => 'orga', 'global_role' => 'moderator']);
        $spaceId = DB::table('spaces')->insertGetId(['name' => 'Club', 'created_by' => $organiser->id]);
        $this->typeId = DB::table('game_types')->insertGetId(['space_id' => $spaceId, 'name' => 'Belote', 'min_players' => 2, 'max_players' => 2]);
        $competitionId = DB::table('competitions')->insertGetId([
            'space_id' => $spaceId, 'name' => 'Coupe', 'status' => 'active',
            'starts_at' => now(), 'ends_at' => now()->addDay(), 'created_by' => $organiser->id,
        ]);
        DB::table('competition_game_types')->insert(['competition_id' => $competitionId, 'game_type_id' => $this->typeId]);
        $sessionId = DB::table('competition_sessions')->insertGetId([
            'competition_id' => $competitionId, 'session_number' => 1, 'referee_name' => 'Arbitre', 'password' => 'x',
        ]);

        $this->alice = DB::table('players')->insertGetId(['space_id' => $spaceId, 'name' => 'Alice']);
        $this->bob = DB::table('players')->insertGetId(['space_id' => $spaceId, 'name' => 'Bob']);
        $this->carol = DB::table('players')->insertGetId(['space_id' => $spaceId, 'name' => 'Carol']);
        foreach ([$this->alice, $this->bob] as $playerId) {
            DB::table('competition_players')->insert(['competition_id' => $competitionId, 'player_id' => $playerId]);
        }

        $this->session = ['session_id' => $sessionId, 'competition_id' => $competitionId, 'space_id' => $spaceId, 'referee_user_id' => null];
    }

    private function refused(callable $action): RefereeActionException
    {
        try {
            $action();
        } catch (RefereeActionException $e) {
            return $e;
        }
        $this->fail('Action acceptée à tort.');
    }

    public function test_game_is_created_without_borrowing_another_account(): void
    {
        $gameId = $this->service->createGame($this->session, $this->typeId, [$this->alice, (string) $this->bob], '  Finale ');

        $game = DB::table('games')->where('id', $gameId)->first();
        $this->assertNull($game->created_by);
        $this->assertSame('Finale', $game->notes);
        $this->assertSame((int) $this->session['session_id'], (int) $game->session_id);
        $this->assertSame(2, DB::table('game_players')->where('game_id', $gameId)->count());
    }

    public function test_game_rules_are_enforced(): void
    {
        $this->assertStringContainsString('inscrits', $this->refused(fn () => $this->service->createGame($this->session, $this->typeId, [$this->alice, $this->carol]))->getMessage());
        $this->assertStringContainsString('maximum 2', $this->refused(fn () => $this->service->createGame($this->session, $this->typeId, [$this->alice, $this->bob, $this->carol]))->getMessage());
        $this->assertSame(403, $this->refused(fn () => $this->service->createGame($this->session, 999999, [$this->alice, $this->bob]))->status);
        $this->refused(fn () => $this->service->createGame($this->session, $this->typeId, []));
        $this->assertSame(0, DB::table('games')->count());
    }

    public function test_restricted_account_cannot_play(): void
    {
        $user = $this->createUser(['username' => 'bloque', 'restrictions' => json_encode(['competitions_participation' => true])]);
        DB::table('players')->where('id', $this->bob)->update(['user_id' => $user->id]);

        $e = $this->refused(fn () => $this->service->createGame($this->session, $this->typeId, [$this->alice, $this->bob]));
        $this->assertSame(403, $e->status);
        $this->assertStringContainsString('Bob', $e->getMessage());
    }

    public function test_pause_duration_bounds(): void
    {
        $this->assertSame(10, $this->service->pause($this->session, '10'));
        $this->assertNotNull(DB::table('competition_sessions')->where('id', $this->session['session_id'])->value('pause_until'));

        $this->assertSame('warning', $this->refused(fn () => $this->service->pause($this->session, 45))->level);
        $this->refused(fn () => $this->service->pause($this->session, '2'));
        $this->refused(fn () => $this->service->pause($this->session, 'dix'));
        $this->refused(fn () => $this->service->pause($this->session, null));
    }

    public function test_member_card_must_match_the_player(): void
    {
        $card = (new MemberCard())->generate($this->alice, (int) $this->session['space_id']);

        $verified = $this->service->verifyCard($this->session, $this->alice, strtolower($card['reference']));
        $this->assertSame($card['reference'], $verified['reference']);

        $this->assertSame(200, $this->refused(fn () => $this->service->verifyCard($this->session, $this->bob, $card['reference']))->status);
        $this->assertSame(404, $this->refused(fn () => $this->service->verifyCard($this->session, $this->carol, $card['reference']))->status);
    }
}
