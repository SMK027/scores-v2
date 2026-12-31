<?php

namespace Tests\Feature;

use App\Services\Jwt;
use App\Support\SiteSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SiteFeaturesTest extends TestCase
{
    use RefreshDatabase;

    private function disable(string $feature, ?string $message = null): void
    {
        SiteSettings::instance()->setMany(['feature.'.$feature => '0', 'feature.'.$feature.'.message' => $message]);
    }

    private function spaceWithMember(string $role = 'member'): array
    {
        $user = $this->createUser();
        $spaceId = DB::table('spaces')->insertGetId(['name' => 'Club', 'created_by' => $user->id]);
        DB::table('space_members')->insert(['space_id' => $spaceId, 'user_id' => $user->id, 'role' => $role]);

        return [$user, $spaceId];
    }

    public function test_features_are_enabled_by_default(): void
    {
        $this->get('/register')->assertOk();
        [$user, $spaceId] = $this->spaceWithMember();
        $this->actingAs($user)->get("/spaces/{$spaceId}/play")->assertOk();
    }

    public function test_disabled_registration_blocks_web_and_api(): void
    {
        $this->disable('registration', 'Ouverture en janvier.');

        $this->get('/register')->assertForbidden()->assertSee('Inscription')->assertSee('Ouverture en janvier.');
        $this->get('/login')->assertOk()->assertDontSee('href="/register"', false);
        $this->postJson('/api/register', ['username' => 'nouveau', 'email' => 'n@example.com', 'password' => 'x'])
            ->assertForbidden()
            ->assertJsonPath('code', 'feature_disabled')
            ->assertJsonPath('feature', 'registration');
    }

    public function test_disabled_feature_hides_sidebar_link_and_blocks_page(): void
    {
        [$user, $spaceId] = $this->spaceWithMember();
        $this->disable('interactive_games');

        $this->actingAs($user)->get("/spaces/{$spaceId}")->assertOk()->assertDontSee("/spaces/{$spaceId}/play\"", false);
        $this->actingAs($user)->get("/spaces/{$spaceId}/play")->assertForbidden();
        $this->actingAs($user)->get("/spaces/{$spaceId}/lobbies")->assertForbidden();
        // Les joueurs ne sont pas concernés.
        $this->actingAs($user)->get("/spaces/{$spaceId}/players")->assertOk();
    }

    public function test_disabled_feature_on_post_redirects_with_flash(): void
    {
        [$user, $spaceId] = $this->spaceWithMember('admin');
        $this->disable('space_transfer');

        $this->actingAs($user)->from("/spaces/{$spaceId}/edit")->post("/spaces/{$spaceId}/export")
            ->assertRedirect("/spaces/{$spaceId}/edit");
        $this->assertStringContainsString('Import / export', session('flash')['message']);
    }

    public function test_global_staff_bypasses_disabled_features(): void
    {
        $this->disable('space_creation');
        $moderator = $this->createUser(['global_role' => 'moderator']);
        $user = $this->createUser();

        $this->actingAs($user)->get('/spaces/create')->assertForbidden();
        $this->actingAs($moderator)->get('/spaces/create')->assertOk();

        $this->withToken(Jwt::encode(['user_id' => $user->id]))->postJson('/api/spaces', ['name' => 'X'])->assertForbidden();
    }

    public function test_admin_can_toggle_features(): void
    {
        $admin = $this->createUser(['global_role' => 'admin']);

        $this->actingAs($admin)->get('/admin/features')->assertOk()->assertSee('Salons multijoueurs');

        // Tout coché sauf les commentaires.
        $enabled = array_fill_keys(array_diff(array_keys(\App\Support\Features::ALL), ['comments']), '1');
        $this->actingAs($admin)->post('/admin/features', ['enabled' => $enabled, 'message' => ['comments' => 'Spam en cours.']])
            ->assertRedirect('/admin/features');

        $this->assertSame('0', DB::table('site_settings')->where('setting_key', 'feature.comments')->value('setting_value'));
        $this->assertSame('Spam en cours.', DB::table('site_settings')->where('setting_key', 'feature.comments.message')->value('setting_value'));
        $this->assertSame('1', DB::table('site_settings')->where('setting_key', 'feature.lobbies')->value('setting_value'));
        $this->assertDatabaseHas('activity_logs', ['action' => 'site.features_update']);
    }

    public function test_moderator_cannot_toggle_features(): void
    {
        $moderator = $this->createUser(['global_role' => 'moderator']);

        $this->actingAs($moderator)->get('/admin/features')->assertRedirect('/');
        $this->actingAs($moderator)->post('/admin/features', ['enabled' => []])->assertRedirect('/');
        $this->assertSame(0, DB::table('site_settings')->count());
    }
}
