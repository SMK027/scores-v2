<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Tests\TestCase;

/**
 * Contrôle d'accès au niveau des routes (connexion, rôle global, espace) et règles Gate.
 */
class AccessControlTest extends TestCase
{
    use RefreshDatabase;

    private User $member;
    private User $outsider;
    private int $spaceId;

    protected function setUp(): void
    {
        parent::setUp();

        $this->member = $this->createUser(['username' => 'membre']);
        $this->outsider = $this->createUser(['username' => 'dehors']);
        $this->spaceId = DB::table('spaces')->insertGetId(['name' => 'Club', 'created_by' => $this->member->id]);
        DB::table('space_members')->insert(['space_id' => $this->spaceId, 'user_id' => $this->member->id, 'role' => 'member']);
    }

    public function test_guest_is_sent_to_login_and_ajax_gets_401(): void
    {
        $this->get('/spaces')->assertRedirect('/login');
        $this->get('/admin')->assertRedirect('/login');
        $this->get("/spaces/{$this->spaceId}/games")->assertRedirect('/login');
        $this->getJson('/notifications/poll')->assertStatus(401)->assertJson(['success' => false]);
    }

    public function test_public_pages_stay_public(): void
    {
        $this->get('/')->assertOk();
        $this->get('/login')->assertOk();
        $this->get('/competition/login')->assertOk();
        $this->get('/profile/membre')->assertOk();
    }

    public function test_profile_routes_are_not_shadowed_by_public_profile(): void
    {
        $this->actingAs($this->member)->get('/profile/edit')->assertOk()->assertSee('name="email"', false);
    }

    public function test_non_member_cannot_enter_space_routes(): void
    {
        foreach (['', '/games', '/players', '/stats', '/competitions', '/search?q=ab'] as $path) {
            $this->actingAs($this->outsider)->get("/spaces/{$this->spaceId}{$path}")->assertRedirect('/spaces');
        }
        $this->actingAs($this->outsider)->getJson("/spaces/{$this->spaceId}/lobbies/1/state")->assertStatus(403);
        $this->actingAs($this->member)->get("/spaces/{$this->spaceId}/games")->assertOk();
    }

    public function test_unknown_space_is_not_found(): void
    {
        $this->actingAs($this->member)->get('/spaces/999999/games')->assertRedirect('/spaces');
    }

    public function test_admin_area_requires_global_staff(): void
    {
        $this->actingAs($this->member)->get('/admin')->assertRedirect('/');
        $moderator = $this->createUser(['username' => 'modo', 'global_role' => 'moderator']);
        $this->actingAs($moderator)->get('/admin')->assertOk();
    }

    public function test_suspended_account_is_logged_out(): void
    {
        DB::table('users')->where('id', $this->member->id)->update(['account_status' => 'suspended']);
        $this->actingAs($this->member->fresh())->get('/spaces')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_space_settings_gate(): void
    {
        $admin = $this->createUser(['username' => 'chef']);
        DB::table('space_members')->insert(['space_id' => $this->spaceId, 'user_id' => $admin->id, 'role' => 'admin']);
        $globalAdmin = $this->createUser(['username' => 'global', 'global_role' => 'admin']);
        $superadmin = $this->createUser(['username' => 'super', 'global_role' => 'superadmin']);

        $this->assertTrue(Gate::forUser($admin)->allows('space.settings', $this->spaceId));
        $this->assertTrue(Gate::forUser($superadmin)->allows('space.settings', $this->spaceId));
        $this->assertFalse(Gate::forUser($this->member)->allows('space.settings', $this->spaceId));
        $this->assertFalse(Gate::forUser($globalAdmin)->allows('space.settings', $this->spaceId));

        $this->actingAs($admin)->get("/spaces/{$this->spaceId}/edit")->assertOk()->assertSee('value="Club"', false);
        $this->actingAs($this->member)->get("/spaces/{$this->spaceId}/edit")->assertRedirect("/spaces/{$this->spaceId}");

        $this->actingAs($this->member)->post("/spaces/{$this->spaceId}/delete")->assertRedirect("/spaces/{$this->spaceId}");
        $this->assertSame(1, DB::table('spaces')->where('id', $this->spaceId)->count());
    }

    public function test_competition_organize_gate(): void
    {
        $this->assertFalse(Gate::forUser($this->member)->allows('competition.organize'));
        $this->assertTrue(Gate::forUser($this->createUser(['username' => 'modo2', 'global_role' => 'moderator']))->allows('competition.organize'));
        $this->actingAs($this->member)->get("/spaces/{$this->spaceId}/competitions/create")->assertRedirect('/');
    }
}
