<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Realtime\Realtime;
use App\Services\RoundService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Écran géant d'une compétition : lien secret révocable, page publique, données, signal temps réel.
 */
class CompetitionScreenTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;
    private int $spaceId;
    private int $competitionId;
    private int $gameId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->staff = $this->createUser(['global_role' => 'admin']);
        $this->spaceId = DB::table('spaces')->insertGetId(['name' => 'Club', 'created_by' => $this->staff->id]);
        DB::table('space_members')->insert(['space_id' => $this->spaceId, 'user_id' => $this->staff->id, 'role' => 'admin']);
        $this->competitionId = DB::table('competitions')->insertGetId([
            'space_id' => $this->spaceId, 'name' => 'Grand tournoi', 'status' => 'active', 'created_by' => $this->staff->id,
            'starts_at' => now()->subDay(), 'ends_at' => now()->addDay(),
        ]);
        $alice = DB::table('players')->insertGetId(['space_id' => $this->spaceId, 'name' => 'Alice']);
        $bob = DB::table('players')->insertGetId(['space_id' => $this->spaceId, 'name' => 'Bob']);
        $typeId = DB::table('game_types')->insertGetId(['space_id' => $this->spaceId, 'name' => 'Belote', 'win_condition' => 'highest_score']);
        $this->gameId = DB::table('games')->insertGetId([
            'space_id' => $this->spaceId, 'competition_id' => $this->competitionId, 'game_type_id' => $typeId,
            'status' => 'in_progress', 'created_by' => $this->staff->id, 'started_at' => now(),
        ]);
        DB::table('game_players')->insert([['game_id' => $this->gameId, 'player_id' => $alice], ['game_id' => $this->gameId, 'player_id' => $bob]]);
    }

    private function token(): ?string
    {
        return DB::table('competitions')->where('id', $this->competitionId)->value('screen_token');
    }

    public function test_staff_creates_regenerates_and_revokes_the_link(): void
    {
        $base = "/spaces/{$this->spaceId}/competitions/{$this->competitionId}";
        $member = $this->createUser();
        DB::table('space_members')->insert(['space_id' => $this->spaceId, 'user_id' => $member->id, 'role' => 'admin']);
        $this->actingAs($member)->post("{$base}/screen")->assertRedirect();
        $this->assertNull($this->token(), 'Seuls les organisateurs de compétitions créent le lien.');

        $this->actingAs($this->staff)->post("{$base}/screen")->assertRedirect("{$base}#ecran-geant");
        $first = $this->token();
        $this->assertMatchesRegularExpression('/^[a-f0-9]{40}$/', (string) $first);
        $this->actingAs($this->staff)->get($base)->assertOk()->assertSee('/screen/' . $first, false);

        $this->actingAs($this->staff)->post("{$base}/screen");
        $this->assertNotSame($first, $this->token());
        $this->get('/screen/' . $first)->assertNotFound();

        $this->actingAs($this->staff)->post("{$base}/screen/revoke");
        $this->assertNull($this->token());
    }

    public function test_public_page_and_live_data(): void
    {
        $this->actingAs($this->staff)->post("/spaces/{$this->spaceId}/competitions/{$this->competitionId}/screen");
        $token = (string) $this->token();
        auth()->logout();
        $this->flushSession();

        $this->get('/screen/' . $token)->assertOk()->assertSee('Grand tournoi')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
        $this->get('/screen/' . str_repeat('0', 40))->assertNotFound();

        $service = new RoundService();
        $game = (new \App\Models\Game())->findWithDetails($this->gameId);
        $roundId = $service->create($game);
        $players = DB::table('game_players')->where('game_id', $this->gameId)->pluck('player_id')->all();
        $service->saveScores($game, (new \App\Models\Round())->findRow($roundId), [$players[0] => 12, $players[1] => 7]);

        $data = $this->getJson('/screen/' . $token . '/data')->assertOk()->json();
        $this->assertSame('Grand tournoi', $data['competition']['name']);
        $this->assertSame('Alice', $data['rankings'][0]['name']);
        $this->assertSame(1, $data['rankings'][0]['rounds_won']);
        $this->assertSame(1, $data['live'][0]['round']);
        $this->assertSame(['Alice', 'Bob'], array_column($data['live'][0]['players'], 'name'));
        $this->assertSame('12', $data['live'][0]['players'][0]['score']);
    }

    public function test_score_changes_signal_open_screens(): void
    {
        config(['scores.realtime.enabled' => true]);
        DB::table('competitions')->where('id', $this->competitionId)->update(['screen_token' => str_repeat('a', 40)]);
        Realtime::flush();

        (new \App\Models\Game())->recalculateTotals($this->gameId);
        $this->assertArrayHasKey('screen.' . str_repeat('a', 40), Realtime::pending());
        Realtime::flush();
    }

    public function test_token_is_not_exported(): void
    {
        DB::table('competitions')->where('id', $this->competitionId)->update(['screen_token' => str_repeat('b', 40)]);
        $response = $this->actingAs($this->staff)->post("/spaces/{$this->spaceId}/export");
        $this->assertStringNotContainsString(str_repeat('b', 40), (string) $response->getContent());
        $this->assertStringContainsString('Grand tournoi', (string) $response->getContent());
    }
}
