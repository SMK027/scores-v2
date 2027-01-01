<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Security\Totp;
use App\Services\Jwt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * API de l'appli mobile pour les fonctionnalités du site : saisons, tableau à élimination,
 * écran géant, recherche globale, exports par lien signé, double authentification et
 * modération des tickets.
 */
class MobileApiFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private User $manager;
    private User $member;
    private int $spaceId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->manager = $this->createUser(['username' => 'gestion']);
        $this->member = $this->createUser(['username' => 'membre']);
        $this->spaceId = DB::table('spaces')->insertGetId(['name' => 'Club des Alizés', 'created_by' => $this->manager->id]);
        DB::table('space_members')->insert([
            ['space_id' => $this->spaceId, 'user_id' => $this->manager->id, 'role' => 'admin'],
            ['space_id' => $this->spaceId, 'user_id' => $this->member->id, 'role' => 'member'],
        ]);
    }

    /** @return array<string, string> */
    private function as(User $user): array
    {
        return ['Authorization' => 'Bearer ' . Jwt::encode(['user_id' => $user->id])];
    }

    public function test_managers_manage_seasons_and_members_read_them(): void
    {
        $url = "/api/spaces/{$this->spaceId}/seasons";
        $this->postJson($url, ['name' => 'Saison 1', 'starts_on' => '2025-01-01', 'ends_on' => '2025-06-30'], $this->as($this->member))->assertForbidden();

        $id = $this->postJson($url, ['name' => 'Saison 1', 'starts_on' => '2025-01-01', 'ends_on' => '2025-06-30'], $this->as($this->manager))
            ->assertCreated()->assertJsonPath('season.state', 'past')->json('season.id');
        $this->postJson($url, ['name' => 'Chevauche', 'starts_on' => '2025-06-01', 'ends_on' => '2025-07-31'], $this->as($this->manager))
            ->assertStatus(422)->assertJsonPath('message', 'Ces dates recouvrent la saison « Saison 1 ».');

        $this->putJson("{$url}/{$id}", ['name' => 'Printemps', 'starts_on' => '2025-01-01', 'ends_on' => '2025-05-31'], $this->as($this->manager))
            ->assertOk()->assertJsonPath('season.name', 'Printemps');
        $this->getJson($url, $this->as($this->member))->assertOk()->assertJsonPath('seasons.0.name', 'Printemps');

        $this->deleteJson("{$url}/{$id}", [], $this->as($this->member))->assertForbidden();
        $this->deleteJson("{$url}/{$id}", [], $this->as($this->manager))->assertOk();
        $this->assertSame(0, DB::table('seasons')->count());
    }

    public function test_bracket_and_screen_are_organized_by_staff_only(): void
    {
        $staff = $this->createUser(['global_role' => 'admin']);
        DB::table('space_members')->insert(['space_id' => $this->spaceId, 'user_id' => $staff->id, 'role' => 'admin']);
        $cid = DB::table('competitions')->insertGetId([
            'space_id' => $this->spaceId, 'name' => 'Coupe', 'status' => 'active', 'created_by' => $staff->id,
            'starts_at' => now()->subDay(), 'ends_at' => now()->addDay(),
        ]);
        $typeId = DB::table('game_types')->insertGetId(['space_id' => $this->spaceId, 'name' => 'Duel', 'win_condition' => 'highest_score', 'min_players' => 2, 'max_players' => 2]);
        DB::table('competition_game_types')->insert(['competition_id' => $cid, 'game_type_id' => $typeId]);
        foreach (['Alice', 'Bob', 'Chloé', 'David'] as $name) {
            $pid = DB::table('players')->insertGetId(['space_id' => $this->spaceId, 'name' => $name]);
            DB::table('competition_players')->insert(['competition_id' => $cid, 'player_id' => $pid]);
        }
        $base = "/api/spaces/{$this->spaceId}/competitions/{$cid}";

        $this->getJson("{$base}/bracket", $this->as($this->member))->assertOk()
            ->assertJsonPath('bracket', null)->assertJsonPath('can_organize', false)->assertJsonPath('seeds', []);
        $this->postJson("{$base}/bracket", ['game_type_id' => $typeId], $this->as($this->member))->assertForbidden();

        $this->getJson("{$base}/bracket", $this->as($staff))->assertOk()->assertJsonCount(4, 'seeds')->assertJsonPath('allowed_game_types.0.name', 'Duel');
        $bracket = $this->postJson("{$base}/bracket", ['game_type_id' => $typeId], $this->as($staff))->assertCreated()->json('bracket');
        $this->assertSame(['Demi-finales', 'Finale'], array_column($bracket['rounds'], 'name'));

        $match = $bracket['rounds'][0]['matches'][0];
        $gameId = $this->postJson("{$base}/bracket/matches/{$match['id']}/start", [], $this->as($staff))->assertCreated()->json('game_id');
        $this->assertSame($cid, (int) DB::table('games')->where('id', $gameId)->value('competition_id'));
        $this->postJson("{$base}/bracket/matches/{$match['id']}/winner", ['player_id' => $match['player1_id']], $this->as($staff))->assertOk()
            ->assertJsonPath('bracket.rounds.0.matches.0.state', 'done');

        $this->getJson($base, $this->as($this->member))->assertOk()->assertJsonPath('has_bracket', true)->assertJsonPath('screen_url', null);
        $this->postJson("{$base}/screen", [], $this->as($this->member))->assertForbidden();
        $url = $this->postJson("{$base}/screen", [], $this->as($staff))->assertOk()->json('screen_url');
        $this->assertStringContainsString('/screen/', (string) $url);
        $this->getJson($base, $this->as($staff))->assertJsonPath('screen_url', $url)->assertJsonPath('can_organize', true);
        $this->deleteJson("{$base}/screen", [], $this->as($staff))->assertOk();
        $this->assertNull(DB::table('competitions')->where('id', $cid)->value('screen_token'));
    }

    public function test_global_search_returns_mobile_targets_without_user_accounts(): void
    {
        $staff = $this->createUser(['global_role' => 'admin', 'username' => 'alizé-admin']);
        DB::table('space_members')->insert(['space_id' => $this->spaceId, 'user_id' => $staff->id, 'role' => 'member']);
        $pid = DB::table('players')->insertGetId(['space_id' => $this->spaceId, 'name' => 'Alizée']);

        $groups = array_column($this->getJson('/api/search?q=aliz', $this->as($staff))->assertOk()->json('groups'), 'items', 'key');

        $this->assertSame(['type' => 'space', 'space_id' => $this->spaceId, 'id' => $this->spaceId], $groups['spaces'][0]['target']);
        $this->assertSame(['type' => 'player', 'space_id' => $this->spaceId, 'id' => $pid], $groups['players'][0]['target']);
        $this->assertArrayNotHasKey('users', $groups);
        $this->getJson('/api/search?q=a', $this->as($staff))->assertOk()->assertJsonPath('groups', []);
    }

    public function test_export_link_is_signed_and_checked(): void
    {
        $typeId = DB::table('game_types')->insertGetId(['space_id' => $this->spaceId, 'name' => 'Belote', 'win_condition' => 'highest_score']);
        $gameId = DB::table('games')->insertGetId(['space_id' => $this->spaceId, 'game_type_id' => $typeId, 'status' => 'completed', 'created_by' => $this->manager->id]);
        $outsider = $this->createUser();

        $this->postJson('/api/exports/link', ['kind' => 'game', 'format' => 'csv', 'space_id' => $this->spaceId, 'game_id' => $gameId], $this->as($outsider))->assertForbidden();
        $this->postJson('/api/exports/link', ['kind' => 'game', 'format' => 'doc', 'space_id' => $this->spaceId, 'game_id' => $gameId], $this->as($this->member))->assertStatus(400);

        $url = $this->postJson('/api/exports/link', ['kind' => 'game', 'format' => 'csv', 'space_id' => $this->spaceId, 'game_id' => $gameId], $this->as($this->member))
            ->assertOk()->json('url');
        $this->get($url)->assertOk()->assertHeader('content-type', 'text/csv; charset=UTF-8');
        $this->get(str_replace('format=csv', 'format=pdf', $url))->assertForbidden();

        $ics = $this->postJson('/api/exports/link', ['kind' => 'competitions_ics', 'space_id' => $this->spaceId], $this->as($this->member))->assertOk()->json('url');
        $this->assertStringContainsString('BEGIN:VCALENDAR', (string) $this->get($ics)->assertOk()->getContent());
    }

    public function test_two_factor_setup_from_the_app(): void
    {
        $headers = $this->as($this->member);
        $this->getJson('/api/profile/security', $headers)->assertOk()->assertJsonPath('status.totp', false)->assertJsonPath('required', false);

        $setup = $this->postJson('/api/profile/security/totp/setup', [], $headers)->assertOk()->json();
        $this->assertStringStartsWith('otpauth://totp/', $setup['uri']);
        $secret = str_replace(' ', '', $setup['secret']);

        $this->postJson('/api/profile/security/totp', ['code' => '000000'], $headers)->assertStatus(422);
        $codes = $this->postJson('/api/profile/security/totp', ['code' => Totp::code($secret, Totp::currentStep())], $headers)
            ->assertOk()->assertJsonPath('status.totp', true)->json('recovery_codes');
        $this->assertNotEmpty($codes);

        $this->postJson('/api/profile/security/recovery', ['password' => 'faux'], $headers)->assertStatus(422);
        $this->postJson('/api/profile/security/recovery', ['password' => 'Secret!Passw0rd'], $headers)->assertOk()->assertJsonCount(count($codes), 'recovery_codes');
        $this->postJson('/api/profile/security/totp/disable', ['password' => 'Secret!Passw0rd'], $headers)->assertOk()->assertJsonPath('status.totp', false);
    }

    public function test_required_two_factor_cannot_be_removed_from_the_app(): void
    {
        config(['scores.two_factor.required' => true]);
        $admin = $this->createUser(['global_role' => 'admin']);
        $secret = Totp::generateSecret();
        DB::table('user_two_factor')->insert(['user_id' => $admin->id, 'totp_secret' => $secret, 'totp_confirmed_at' => now()]);

        $this->postJson('/api/profile/security/totp/disable', ['password' => 'Secret!Passw0rd'], $this->as($admin))->assertStatus(409);
    }

    public function test_staff_triages_tickets_from_the_app(): void
    {
        $moderator = $this->createUser(['global_role' => 'moderator', 'username' => 'modo']);
        $ticketId = DB::table('contact_tickets')->insertGetId([
            'space_id' => $this->spaceId, 'user_id' => $this->manager->id, 'category' => 'assistance', 'subject' => 'Aide', 'status' => 'open',
        ]);
        DB::table('contact_messages')->insert(['ticket_id' => $ticketId, 'user_id' => $this->manager->id, 'body' => 'Bonjour']);
        $tag = DB::table('ticket_tags')->insertGetId(['name' => 'doublon', 'color' => '#ff0000']);

        $this->getJson('/api/moderation/tickets', $this->as($this->manager))->assertForbidden();
        $this->getJson('/api/moderation/tickets', $this->as($moderator))->assertOk()
            ->assertJsonPath('data.0.id', $ticketId)->assertJsonFragment(['id' => $moderator->id, 'username' => 'modo']);

        $this->putJson("/api/moderation/tickets/{$ticketId}/triage", ['category' => 'bug_report', 'priority' => 'nope'], $this->as($moderator))->assertStatus(422);
        $this->putJson("/api/moderation/tickets/{$ticketId}/triage", [
            'category' => 'bug_report', 'priority' => 'urgent', 'assigned_to' => $moderator->id, 'tags' => [$tag],
        ], $this->as($moderator))->assertOk()->assertJsonPath('ticket.priority', 'urgent')->assertJsonPath('ticket.tags.0.name', 'doublon');

        $this->postJson("/api/moderation/tickets/{$ticketId}/reply", ['body' => 'On regarde.'], $this->as($moderator))->assertOk()->assertJsonCount(2, 'messages');
        $this->putJson("/api/moderation/tickets/{$ticketId}/status", ['status' => 'closed'], $this->as($moderator))->assertOk()->assertJsonPath('ticket.status', 'closed');

        // Côté espace, le tri reste interne.
        $this->getJson("/api/spaces/{$this->spaceId}/tickets/{$ticketId}", $this->as($this->manager))->assertOk()->assertJsonMissingPath('ticket.priority');
    }

    public function test_admin_without_second_factor_cannot_moderate(): void
    {
        config(['scores.two_factor.required' => true]);
        $admin = $this->createUser(['global_role' => 'admin']);
        $this->getJson('/api/moderation/tickets', $this->as($admin))->assertForbidden();
    }
}
