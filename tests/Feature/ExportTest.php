<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Services\Export;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Exports CSV / PDF (partie, classement, leaderboard) et calendrier .ics des compétitions.
 */
class ExportTest extends TestCase
{
    use RefreshDatabase;

    private User $member;
    private int $spaceId;
    private int $gameId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->member = $this->createUser();
        $this->spaceId = DB::table('spaces')->insertGetId(['name' => 'Club d\'été', 'created_by' => $this->member->id]);
        DB::table('space_members')->insert(['space_id' => $this->spaceId, 'user_id' => $this->member->id, 'role' => 'member']);
        $alice = DB::table('players')->insertGetId(['space_id' => $this->spaceId, 'name' => 'Alice']);
        $evil = DB::table('players')->insertGetId(['space_id' => $this->spaceId, 'name' => '=HYPERLINK("x")']);
        $typeId = DB::table('game_types')->insertGetId(['space_id' => $this->spaceId, 'name' => 'Tarot', 'win_condition' => 'highest_score']);
        $this->gameId = DB::table('games')->insertGetId([
            'space_id' => $this->spaceId, 'game_type_id' => $typeId, 'status' => 'completed',
            'started_at' => '2026-06-01 20:00:00', 'ended_at' => '2026-06-01 21:00:00', 'created_by' => $this->member->id,
        ]);
        DB::table('game_players')->insert([
            ['game_id' => $this->gameId, 'player_id' => $alice, 'total_score' => 12.5, 'rank' => 1, 'is_winner' => 1],
            ['game_id' => $this->gameId, 'player_id' => $evil, 'total_score' => 4, 'rank' => 2, 'is_winner' => 0],
        ]);
        $roundId = DB::table('rounds')->insertGetId(['game_id' => $this->gameId, 'round_number' => 1, 'status' => 'completed']);
        DB::table('round_scores')->insert([
            ['round_id' => $roundId, 'player_id' => $alice, 'score' => 12.5],
            ['round_id' => $roundId, 'player_id' => $evil, 'score' => 4],
        ]);
        DB::table('player_day_stats')->insert([
            ['space_id' => $this->spaceId, 'day' => '2026-06-01', 'player_id' => $alice, 'played' => 1, 'won' => 1],
            ['space_id' => $this->spaceId, 'day' => '2026-06-01', 'player_id' => $evil, 'played' => 1, 'won' => 0],
        ]);
    }

    public function test_game_csv_neutralises_formulas_and_uses_french_format(): void
    {
        $response = $this->actingAs($this->member)->get("/spaces/{$this->spaceId}/games/{$this->gameId}/export/csv");
        $response->assertOk()->assertHeader('Content-Type', 'text/csv; charset=UTF-8');
        $this->assertStringContainsString('tarot-2026-06-01-' . $this->gameId . '.csv', (string) $response->headers->get('Content-Disposition'));

        $csv = $response->streamedContent();
        $this->assertStringStartsWith("\xEF\xBB\xBF", $csv);
        $this->assertStringContainsString("\"'=HYPERLINK(\"\"x\"\")\"", $csv, 'Formule préfixée par une apostrophe.');
        $this->assertStringContainsString("\"Manche 1\";12,5;4\r\n", $csv);
        $this->assertStringContainsString("Rang;1;2\r\n", $csv);
    }

    public function test_pdf_exports_are_generated(): void
    {
        foreach (["/spaces/{$this->spaceId}/games/{$this->gameId}/export/pdf", "/spaces/{$this->spaceId}/ranking/export/pdf", '/leaderboard/export/pdf'] as $url) {
            $response = $this->actingAs($this->member)->get($url);
            $response->assertOk()->assertHeader('Content-Type', 'application/pdf');
            $this->assertStringStartsWith('%PDF-', (string) $response->getContent(), $url);
        }
        $this->actingAs($this->member)->get("/spaces/{$this->spaceId}/games/{$this->gameId}/export/xls")->assertNotFound();
    }

    public function test_ranking_csv_follows_season_filter(): void
    {
        $csv = $this->actingAs($this->member)->get("/spaces/{$this->spaceId}/ranking/export/csv")->streamedContent();
        $this->assertStringContainsString("1;Alice;1;1;100\r\n", $csv);
        $this->assertStringContainsString("2;\"'=HYPERLINK(\"\"x\"\")\";1;0;0\r\n", $csv);

        $seasonId = DB::table('seasons')->insertGetId(['space_id' => $this->spaceId, 'name' => 'Hiver', 'starts_on' => '2026-01-01', 'ends_on' => '2026-03-31']);
        $csv = $this->actingAs($this->member)->get("/spaces/{$this->spaceId}/ranking/export/csv?season={$seasonId}")->streamedContent();
        $this->assertStringNotContainsString('Alice', $csv);
    }

    public function test_exports_require_space_membership(): void
    {
        $outsider = $this->createUser();
        $this->actingAs($outsider)->get("/spaces/{$this->spaceId}/games/{$this->gameId}/export/csv")->assertRedirect('/spaces');
        $this->actingAs($outsider)->get("/spaces/{$this->spaceId}/competitions.ics")->assertRedirect('/spaces');
    }

    public function test_competition_calendar(): void
    {
        $cid = DB::table('competitions')->insertGetId([
            'space_id' => $this->spaceId, 'name' => 'Coupe, été; finale', 'description' => "Ligne 1\nLigne 2", 'status' => 'planned',
            'created_by' => $this->member->id, 'starts_at' => '2026-07-14 14:00:00', 'ends_at' => '2026-07-14 18:00:00',
        ]);
        config(['app.timezone' => 'Europe/Paris']);

        $response = $this->actingAs($this->member)->get("/spaces/{$this->spaceId}/competitions/{$cid}/calendar.ics");
        $response->assertOk()->assertHeader('Content-Type', 'text/calendar; charset=UTF-8');
        $ics = (string) $response->getContent();
        $this->assertStringContainsString("DTSTART:20260714T120000Z\r\n", $ics, 'Heure de Paris convertie en UTC.');
        $this->assertStringContainsString('SUMMARY:🏆 Coupe\, été\; finale', $ics);
        $this->assertStringContainsString('DESCRIPTION:Ligne 1\nLigne 2', $ics);
        $this->assertStringContainsString('STATUS:TENTATIVE', $ics);
        $this->assertStringContainsString("UID:competition-{$cid}@", $ics);

        $this->actingAs($this->member)->get("/spaces/{$this->spaceId}/competitions.ics")->assertOk()->assertSee('BEGIN:VEVENT', false);
    }

    public function test_ics_folding_keeps_utf8_characters_whole(): void
    {
        $folded = Export::icsFold('SUMMARY:' . str_repeat('é', 60));
        foreach (explode("\r\n", $folded) as $line) {
            $this->assertLessThanOrEqual(75, strlen($line));
            $this->assertTrue(mb_check_encoding($line, 'UTF-8'));
        }
        $this->assertSame('SUMMARY:' . str_repeat('é', 60), str_replace("\r\n ", '', $folded));
        $this->assertSame('export.csv', Export::filename('***', 'csv'));
    }
}
