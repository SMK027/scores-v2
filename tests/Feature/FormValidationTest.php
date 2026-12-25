<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Validation des formulaires : messages en français, saisie conservée, valeurs refusées.
 */
class FormValidationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private int $spaceId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = $this->createUser(['username' => 'gerant']);
        $this->spaceId = DB::table('spaces')->insertGetId(['name' => 'Club', 'created_by' => $this->admin->id]);
        DB::table('space_members')->insert(['space_id' => $this->spaceId, 'user_id' => $this->admin->id, 'role' => 'admin']);
    }

    public function test_invalid_game_type_redirects_back_with_errors_and_input(): void
    {
        $form = "/spaces/{$this->spaceId}/game-types/create";

        $this->actingAs($this->admin)
            ->from($form)
            ->post($form, ['name' => 'Tarot', 'win_condition' => 'n_importe_quoi', 'min_players' => 4, 'max_players' => 2])
            ->assertRedirect($form)
            ->assertSessionHasErrors(['win_condition', 'max_players'])
            ->assertSessionHasInput('name', 'Tarot');

        $this->assertSame(0, DB::table('game_types')->where('space_id', $this->spaceId)->count());

        $page = $this->actingAs($this->admin)
            ->from($form)
            ->followingRedirects()
            ->post($form, ['name' => 'Tarot', 'win_condition' => 'highest_score', 'min_players' => 4, 'max_players' => 2]);
        $page->assertSee('value="Tarot"', false);
        $page->assertSee('Le nombre maximum de joueurs doit être supérieur ou égal au minimum.');
        $page->assertSee('aria-invalid="true"', false);
    }

    public function test_valid_game_type_uses_defaults(): void
    {
        $this->actingAs($this->admin)
            ->post("/spaces/{$this->spaceId}/game-types/create", ['name' => '  Belote ', 'description' => '   ', 'min_players' => '', 'max_players' => ''])
            ->assertRedirect("/spaces/{$this->spaceId}/game-types");

        $type = DB::table('game_types')->where('space_id', $this->spaceId)->first();
        $this->assertSame('Belote', $type->name);
        $this->assertNull($type->description);
        $this->assertSame('highest_score', $type->win_condition);
        $this->assertSame(2, (int) $type->min_players);
        $this->assertNull($type->max_players);
    }

    public function test_space_name_is_required_and_color_must_be_hex(): void
    {
        $form = "/spaces/{$this->spaceId}/edit";

        $this->actingAs($this->admin)
            ->from($form)
            ->post($form, ['name' => '', 'color' => 'rouge'])
            ->assertRedirect($form)
            ->assertSessionHasErrors(['name' => 'Le nom de l\'espace est requis.', 'color']);

        $this->assertSame('Club', DB::table('spaces')->where('id', $this->spaceId)->value('name'));
    }

    public function test_player_cannot_be_linked_to_a_non_member(): void
    {
        $stranger = $this->createUser(['username' => 'inconnu']);

        $this->actingAs($this->admin)
            ->post("/spaces/{$this->spaceId}/players/create", ['name' => 'Joueur', 'user_id' => $stranger->id])
            ->assertRedirect("/spaces/{$this->spaceId}/players/create");

        $this->assertSame(0, DB::table('players')->where('space_id', $this->spaceId)->count());
    }

    public function test_competition_end_must_follow_start(): void
    {
        $moderator = $this->createUser(['username' => 'modo', 'global_role' => 'moderator']);
        DB::table('space_members')->insert(['space_id' => $this->spaceId, 'user_id' => $moderator->id, 'role' => 'admin']);
        $typeId = DB::table('game_types')->insertGetId(['space_id' => $this->spaceId, 'name' => 'Belote']);
        $form = "/spaces/{$this->spaceId}/competitions/create";

        $this->actingAs($moderator)
            ->from($form)
            ->post($form, [
                'name' => 'Coupe', 'starts_at' => '2026-12-31T10:00', 'ends_at' => '2026-12-30T10:00',
                'allowed_game_type_ids' => [$typeId], 'referee_names' => ['Arbitre'],
            ])
            ->assertRedirect($form)
            ->assertSessionHasErrors(['ends_at']);

        $this->assertSame(0, DB::table('competitions')->count());
    }

    public function test_manual_error_keeps_input_without_password(): void
    {
        $this->from('/login')
            ->post('/login', ['email' => 'personne@example.com', 'password' => 'secret123'])
            ->assertSessionHasInput('email', 'personne@example.com')
            ->assertSessionMissing('_old_input.password');
    }

    public function test_unauthenticated_post_is_redirected_before_validation(): void
    {
        $this->post("/spaces/{$this->spaceId}/game-types/create", [])
            ->assertRedirect('/login')
            ->assertSessionDoesntHaveErrors();
    }
}
