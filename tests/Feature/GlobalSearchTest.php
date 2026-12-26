<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Recherche globale (Ctrl+K) : limitée aux espaces de l'utilisateur,
 * comptes utilisateurs réservés au personnel global.
 */
class GlobalSearchTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private int $mine;
    private int $other;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->createUser(['username' => 'joueuse']);
        $owner = $this->createUser(['username' => 'proprio']);
        $this->mine = DB::table('spaces')->insertGetId(['name' => 'Club des Alizés', 'created_by' => $this->user->id]);
        $this->other = DB::table('spaces')->insertGetId(['name' => 'Club Alien', 'created_by' => $owner->id]);
        DB::table('space_members')->insert([
            ['space_id' => $this->mine, 'user_id' => $this->user->id, 'role' => 'member'],
            ['space_id' => $this->other, 'user_id' => $owner->id, 'role' => 'admin'],
        ]);
    }

    /** @return array<string, list<array{label: string, hint: string, url: string}>> */
    private function search(string $q, ?User $as = null): array
    {
        $json = $this->actingAs($as ?? $this->user)->getJson('/search/global?q=' . urlencode($q))->assertOk()->json();

        return array_column($json['groups'], 'items', 'key');
    }

    public function test_results_are_limited_to_member_spaces(): void
    {
        DB::table('players')->insert([
            ['space_id' => $this->mine, 'name' => 'Alice'],
            ['space_id' => $this->other, 'name' => 'Alix'],
        ]);
        DB::table('players')->insert(['space_id' => $this->mine, 'name' => 'Alissa', 'deleted_at' => now()]);

        $groups = $this->search('ali');

        $this->assertSame(['Club des Alizés'], array_column($groups['spaces'], 'label'));
        $this->assertSame(['Alice'], array_column($groups['players'], 'label'));
        $this->assertSame("/spaces/{$this->mine}/players?q=Alice", $groups['players'][0]['url']);
        $this->assertArrayNotHasKey('users', $groups);
    }

    public function test_games_found_by_number_player_and_type(): void
    {
        $typeId = DB::table('game_types')->insertGetId(['space_id' => $this->mine, 'name' => 'Belote', 'win_condition' => 'highest_score']);
        $playerId = DB::table('players')->insertGetId(['space_id' => $this->mine, 'name' => 'Bérénice']);
        $gameId = DB::table('games')->insertGetId(['space_id' => $this->mine, 'game_type_id' => $typeId, 'status' => 'completed', 'created_by' => $this->user->id]);
        DB::table('game_players')->insert(['game_id' => $gameId, 'player_id' => $playerId]);

        $this->assertSame("Belote #{$gameId}", $this->search("#{$gameId}")['games'][0]['label']);
        $this->assertSame("/spaces/{$this->mine}/games/{$gameId}", $this->search('Bérénice')['games'][0]['url']);
        $this->assertCount(1, $this->search('belo')['game_types']);
    }

    public function test_wildcards_and_short_queries_return_nothing(): void
    {
        DB::table('players')->insert(['space_id' => $this->mine, 'name' => 'Alice']);

        $this->assertSame([], $this->search('%%'));
        $this->assertSame([], $this->search('a'));
    }

    public function test_staff_also_get_users(): void
    {
        $admin = $this->createUser(['username' => 'chef', 'global_role' => 'admin']);

        $users = $this->search('proprio', $admin)['users'];

        $this->assertSame('proprio', $users[0]['label']);
        $this->assertSame('/admin/users?username=proprio', $users[0]['url']);
    }

    public function test_guests_are_redirected(): void
    {
        $this->get('/search/global?q=ali')->assertRedirect();
    }

    public function test_palette_is_rendered_for_authenticated_users_only(): void
    {
        $html = $this->actingAs($this->user)->get("/spaces/{$this->mine}")->assertOk()
            ->assertSee('id="commandPalette"', false)
            ->assertSee('aria-keyshortcuts="Control+K Meta+K"', false)
            ->getContent();

        $this->assertMatchesRegularExpression("/data-commands='([^']*)'/", $html);
        preg_match("/data-commands='([^']*)'/", $html, $m);
        $urls = array_column(json_decode(html_entity_decode($m[1]), true), 'url');
        $this->assertContains("/spaces/{$this->mine}/games/create", $urls);
        $this->assertNotContains("/spaces/{$this->mine}/players/create", $urls);   // réservé aux gestionnaires
        $this->assertNotContains('/admin', $urls);

        auth()->logout();
        $this->flushSession();
        $this->get('/login')->assertOk()->assertDontSee('id="commandPalette"', false);
    }
}
