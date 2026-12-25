<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Export / import complet d'un espace : aller-retour fidèle et contrôle du checksum.
 */
class SpaceTransferTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private int $sourceId;
    private int $targetId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->createUser(['username' => 'organisateur']);
        $this->sourceId = $this->space('Source');
        $this->targetId = $this->space('Cible');

        $alice = DB::table('players')->insertGetId(['space_id' => $this->sourceId, 'name' => 'Alice']);
        $bob = DB::table('players')->insertGetId(['space_id' => $this->sourceId, 'name' => 'Bob']);
        $typeId = DB::table('game_types')->insertGetId(['space_id' => $this->sourceId, 'name' => 'Tarot', 'win_condition' => 'lowest_score']);

        $competitionId = DB::table('competitions')->insertGetId([
            'space_id' => $this->sourceId, 'name' => 'Coupe', 'status' => 'active',
            'starts_at' => now(), 'ends_at' => now()->addDay(), 'created_by' => $this->admin->id,
        ]);
        $sessionId = DB::table('competition_sessions')->insertGetId([
            'competition_id' => $competitionId, 'session_number' => 1, 'referee_name' => 'Arbitre', 'password' => password_hash('x', PASSWORD_DEFAULT),
        ]);

        $gameId = DB::table('games')->insertGetId([
            'space_id' => $this->sourceId, 'game_type_id' => $typeId, 'competition_id' => $competitionId, 'session_id' => $sessionId,
            'status' => 'completed', 'created_by' => $this->admin->id, 'notes' => 'Finale',
        ]);
        DB::table('game_players')->insert([
            ['game_id' => $gameId, 'player_id' => $alice, 'total_score' => 3, 'rank' => 1, 'is_winner' => 1],
            ['game_id' => $gameId, 'player_id' => $bob, 'total_score' => 7, 'rank' => 2, 'is_winner' => 0],
        ]);
        $roundId = DB::table('rounds')->insertGetId([
            'game_id' => $gameId, 'round_number' => 1, 'status' => 'completed', 'started_at' => now()->subHour(), 'ended_at' => now(),
        ]);
        DB::table('round_scores')->insert([
            ['round_id' => $roundId, 'player_id' => $alice, 'score' => 3],
            ['round_id' => $roundId, 'player_id' => $bob, 'score' => 7],
        ]);
        DB::table('round_pauses')->insert(['round_id' => $roundId, 'paused_at' => now()->subMinutes(30), 'resumed_at' => now()->subMinutes(20), 'duration_seconds' => 600]);
        DB::table('comments')->insert(['game_id' => $gameId, 'user_id' => $this->admin->id, 'content' => 'Belle partie']);

        // Données de la cible, écrasées par l'import
        DB::table('players')->insert(['space_id' => $this->targetId, 'name' => 'Ancien']);
    }

    private function space(string $name): int
    {
        $id = DB::table('spaces')->insertGetId(['name' => $name, 'created_by' => $this->admin->id]);
        DB::table('space_members')->insert(['space_id' => $id, 'user_id' => $this->admin->id, 'role' => 'admin']);

        return $id;
    }

    private function export(): array
    {
        $response = $this->actingAs($this->admin)->post("/spaces/{$this->sourceId}/export");
        $response->assertOk();

        return json_decode((string) $response->getContent(), true);
    }

    private function import(array $payload)
    {
        $file = UploadedFile::fake()->createWithContent('export.json', json_encode($payload, JSON_UNESCAPED_UNICODE));

        return $this->actingAs($this->admin)->post("/spaces/{$this->targetId}/import", ['space_import' => $file]);
    }

    public function test_export_contains_nested_data_without_referee_passwords(): void
    {
        $export = $this->export();

        $this->assertSame('scores-space-export-v1', $export['format']);
        $this->assertSame('sha256', $export['checksum']['algorithm']);
        $game = $export['data']['games'][0];
        $this->assertSame('Tarot', $game['game_type_name']);
        $this->assertSame(2, (int) $game['player_count']);
        $this->assertCount(2, $game['players']);
        $this->assertCount(2, $game['rounds'][0]['scores']);
        $this->assertCount(1, $game['rounds'][0]['pauses']);
        $this->assertSame('Alice', $game['rounds'][0]['ranking'][0]['player_name']);
        $this->assertSame('organisateur', $game['comments'][0]['author_username']);
        $this->assertArrayNotHasKey('password', $export['data']['competitions'][0]['sessions'][0]);
    }

    public function test_import_replaces_target_data_and_remaps_ids(): void
    {
        $this->import($this->export())->assertRedirect("/spaces/{$this->targetId}/edit");

        $this->assertSame(['Alice', 'Bob'], DB::table('players')->where('space_id', $this->targetId)->orderBy('name')->pluck('name')->all());
        $this->assertSame('Source', DB::table('spaces')->where('id', $this->targetId)->value('name'));

        $game = DB::table('games')->where('space_id', $this->targetId)->first();
        $this->assertNotNull($game);
        $this->assertSame('Finale', $game->notes);
        $this->assertSame('Tarot', DB::table('game_types')->where('id', $game->game_type_id)->value('name'));

        $competition = DB::table('competitions')->where('space_id', $this->targetId)->first();
        $this->assertSame((int) $competition->id, (int) $game->competition_id);
        $session = DB::table('competition_sessions')->where('competition_id', $competition->id)->first();
        $this->assertSame((int) $session->id, (int) $game->session_id);
        $this->assertTrue(str_starts_with((string) $session->password, '$2y$'));

        $this->assertSame(2, DB::table('game_players')->where('game_id', $game->id)->count());
        $roundId = DB::table('rounds')->where('game_id', $game->id)->value('id');
        $this->assertSame(2, DB::table('round_scores')->where('round_id', $roundId)->count());
        $this->assertSame(1, DB::table('round_pauses')->where('round_id', $roundId)->count());
        $this->assertSame('Belle partie', DB::table('comments')->where('game_id', $game->id)->value('content'));

        // La source reste intacte
        $this->assertSame(1, DB::table('games')->where('space_id', $this->sourceId)->count());
    }

    public function test_tampered_export_is_rejected_and_logged(): void
    {
        $export = $this->export();
        $export['data']['players'][0]['name'] = 'Mallory';

        $this->import($export)->assertRedirect("/spaces/{$this->targetId}/edit");

        $this->assertSame(['Ancien'], DB::table('players')->where('space_id', $this->targetId)->pluck('name')->all());
        $this->assertSame(1, DB::table('activity_logs')->where(['scope_id' => $this->targetId, 'action' => 'space.import.checksum_invalid'])->count());
    }

    public function test_three_checksum_failures_restrict_imports(): void
    {
        $export = $this->export();
        $export['checksum']['value'] = str_repeat('0', 64);

        foreach (range(1, 3) as $_) {
            $this->import($export);
        }

        $restrictions = json_decode((string) DB::table('spaces')->where('id', $this->targetId)->value('restrictions'), true);
        $this->assertTrue((bool) ($restrictions['imports'] ?? false));
    }
}
