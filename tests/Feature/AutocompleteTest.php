<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Auto-complétion : listes de données rendues en <select data-combobox>
 * et recherche serveur des pseudos réservée au personnel.
 */
class AutocompleteTest extends TestCase
{
    use RefreshDatabase;

    public function test_game_form_uses_comboboxes_with_escaped_labels(): void
    {
        $user = $this->createUser();
        $spaceId = DB::table('spaces')->insertGetId(['name' => 'Club', 'created_by' => $user->id]);
        DB::table('space_members')->insert(['space_id' => $spaceId, 'user_id' => $user->id, 'role' => 'admin']);
        DB::table('game_types')->insert(['space_id' => $spaceId, 'name' => 'Belote', 'win_condition' => 'highest_score', 'min_players' => 2, 'max_players' => 4]);
        DB::table('players')->insert([
            ['space_id' => $spaceId, 'name' => '<img src=x onerror=alert(1)>'],
            ['space_id' => $spaceId, 'name' => 'Bob'],
        ]);

        $this->actingAs($user)->get("/spaces/{$spaceId}/games/create")->assertOk()
            ->assertSee('name="game_type_id" class="form-control" required data-combobox', false)
            ->assertSee('name="player_ids[]" class="form-control" multiple data-combobox', false)
            ->assertSee('data-min="2"', false)
            ->assertSee('data-max="4"', false)
            ->assertSee('&lt;img src=x onerror=alert(1)&gt;', false)
            ->assertDontSee('<img src=x onerror=alert(1)>', false);
    }

    public function test_user_search_returns_suggestions_for_staff(): void
    {
        $admin = $this->createUser(['username' => 'chef', 'global_role' => 'admin']);
        $this->createUser(['username' => 'alicia', 'email' => 'alicia@example.com']);
        $this->createUser(['username' => 'malice', 'email' => 'm@example.com']);
        $this->createUser(['username' => 'bob', 'email' => 'bob@example.com']);

        $rows = $this->actingAs($admin)->getJson('/admin/users/search?q=ali')->assertOk()->json();

        $this->assertSame(['alicia', 'malice'], array_column($rows, 'value'));
        $this->assertSame('alicia@example.com', $rows[0]['hint']);
    }

    public function test_user_search_treats_wildcards_literally(): void
    {
        $admin = $this->createUser(['username' => 'chef', 'global_role' => 'admin']);
        $this->createUser(['username' => 'bob']);

        $this->actingAs($admin)->getJson('/admin/users/search?q=%25')->assertOk()->assertExactJson([]);
    }

    public function test_user_search_is_staff_only(): void
    {
        $user = $this->createUser();

        $response = $this->actingAs($user)->get('/admin/users/search?q=a');
        $this->assertNotSame(200, $response->getStatusCode());
    }

    public function test_ban_search_returns_combobox_fields(): void
    {
        $admin = $this->createUser(['username' => 'chef', 'global_role' => 'admin']);
        $target = $this->createUser(['username' => 'cible', 'email' => 'cible@example.com']);

        $this->actingAs($admin)->getJson('/admin/bans/users/search?q=cib')->assertOk()
            ->assertJsonPath('results.0.value', $target->id)
            ->assertJsonPath('results.0.label', 'cible')
            ->assertJsonPath('results.0.hint', 'cible@example.com');
    }

    public function test_players_page_has_search_field(): void
    {
        $user = $this->createUser();
        $spaceId = DB::table('spaces')->insertGetId(['name' => 'Club', 'created_by' => $user->id]);
        DB::table('space_members')->insert(['space_id' => $spaceId, 'user_id' => $user->id, 'role' => 'admin']);
        DB::table('players')->insert(['space_id' => $spaceId, 'name' => 'Alice']);

        $this->actingAs($user)->get("/spaces/{$spaceId}/players")->assertOk()
            ->assertSee('data-table-toolbar="on"', false)
            ->assertSee('data-table-filter-placeholder="Rechercher un joueur ou un compte lié…"', false);
    }
}
