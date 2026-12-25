<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\CompetitionSession;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CompetitionSessionPasswordTest extends TestCase
{
    use RefreshDatabase;

    /** @return array{0: int, 1: int, 2: User} [spaceId, competitionId, organisateur] */
    private function createCompetition(): array
    {
        $owner = $this->createUser(['global_role' => 'moderator']);
        $this->actingAs($owner)->post('/spaces/create', ['name' => 'Club', 'description' => ''])->assertRedirect();
        $spaceId = (int) DB::table('spaces')->where('name', 'Club')->value('id');

        $gameTypeId = (int) DB::table('game_types')->value('id');
        $this->post("/spaces/{$spaceId}/competitions/create", [
            'name' => 'Tournoi',
            'starts_at' => '2026-01-01 10:00:00',
            'ends_at' => '2030-01-01 10:00:00',
            'allowed_game_type_ids' => [$gameTypeId],
            'referee_names' => ['Alice'],
            'referee_emails' => [''],
            'referee_user_ids' => [''],
        ])->assertRedirect();

        $competitionId = (int) DB::table('competitions')->where('name', 'Tournoi')->value('id');
        DB::table('competitions')->where('id', $competitionId)->update(['status' => 'active']);

        return [$spaceId, $competitionId, $owner];
    }

    public function test_password_is_hashed_and_shown_only_once(): void
    {
        [$spaceId, $competitionId] = $this->createCompetition();

        $generated = session('referee_passwords');
        $this->assertCount(1, $generated);
        $plain = $generated[0]['password'];

        $stored = (string) DB::table('competition_sessions')->where('competition_id', $competitionId)->value('password');
        $this->assertNotSame($plain, $stored);
        $this->assertTrue(password_verify($plain, $stored));

        // Affiché sur la page qui suit la création…
        $this->get("/spaces/{$spaceId}/competitions/{$competitionId}")->assertOk()->assertSee($plain);
        // …puis plus jamais.
        $this->get("/spaces/{$spaceId}/competitions/{$competitionId}")->assertOk()->assertDontSee($plain);
    }

    public function test_referee_can_log_in_with_plain_password(): void
    {
        [, $competitionId] = $this->createCompetition();
        $plain = session('referee_passwords')[0]['password'];
        auth()->logout();

        $model = new CompetitionSession();
        $this->assertNull($model->authenticate($competitionId, 1, 'mauvais'));
        $session = $model->authenticate($competitionId, 1, $plain);
        $this->assertNotNull($session);
        $this->assertArrayNotHasKey('password', $session);

        $this->postJson('/api/referee/login', [
            'competition_id' => $competitionId,
            'session_number' => 1,
            'password' => $plain,
        ])->assertOk()->assertJsonStructure(['token']);
    }

    public function test_reset_generates_new_hashed_password(): void
    {
        [$spaceId, $competitionId] = $this->createCompetition();
        $old = session('referee_passwords')[0]['password'];
        $sessionId = (int) DB::table('competition_sessions')->where('competition_id', $competitionId)->value('id');

        $this->post("/spaces/{$spaceId}/competitions/{$competitionId}/sessions/{$sessionId}/reset-password")->assertRedirect();

        $new = session('referee_passwords')[0]['password'];
        $this->assertNotSame($old, $new);
        $stored = (string) DB::table('competition_sessions')->where('id', $sessionId)->value('password');
        $this->assertTrue(password_verify($new, $stored));
        $this->assertFalse(password_verify($old, $stored));
    }
}
