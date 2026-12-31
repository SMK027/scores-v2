<?php

namespace Tests\Feature;

use App\Models\Announcement;
use App\Services\Jwt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AnnouncementTest extends TestCase
{
    use RefreshDatabase;

    private function announce(array $overrides = []): int
    {
        $id = DB::table('announcements')->insertGetId(array_merge([
            'message' => 'Nouvelle saison ouverte',
            'type' => 'info',
            'audience' => 'all',
            'dismissible' => 1,
            'is_active' => 1,
        ], $overrides));
        Announcement::flushCache();

        return $id;
    }

    public function test_active_announcement_is_shown_on_site_and_api(): void
    {
        $this->announce(['title' => 'Bonne année', 'link_url' => '/legal', 'link_label' => 'Voir']);

        $this->get('/')->assertOk()->assertSee('Bonne année')->assertSee('Nouvelle saison ouverte')->assertSee('href="/legal"', false);
        $this->getJson('/api/site-status')->assertOk()
            ->assertJsonPath('announcements.0.title', 'Bonne année')
            ->assertJsonPath('announcements.0.dismissible', true);
    }

    public function test_broadcast_period_is_respected(): void
    {
        $this->announce(['message' => 'Future', 'starts_at' => now()->addDay()]);
        $this->announce(['message' => 'Passée', 'ends_at' => now()->subMinute()]);
        $this->announce(['message' => 'Désactivée', 'is_active' => 0]);
        $this->announce(['message' => 'En cours', 'starts_at' => now()->subHour(), 'ends_at' => now()->addHour()]);

        $this->get('/')->assertSee('En cours')->assertDontSee('Future')->assertDontSee('Passée')->assertDontSee('Désactivée');
    }

    public function test_audience_filters_viewers(): void
    {
        $this->announce(['message' => 'Pour les connectés', 'audience' => 'authenticated']);
        $this->announce(['message' => 'Pour les visiteurs', 'audience' => 'guests']);
        $this->announce(['message' => 'Pour le staff', 'audience' => 'staff']);
        $user = $this->createUser();
        $moderator = $this->createUser(['global_role' => 'moderator']);

        $this->get('/')->assertSee('Pour les visiteurs')->assertDontSee('Pour les connectés')->assertDontSee('Pour le staff');
        $this->actingAs($user)->get('/spaces')->assertSee('Pour les connectés')->assertDontSee('Pour les visiteurs')->assertDontSee('Pour le staff');
        $this->actingAs($moderator)->get('/spaces')->assertSee('Pour le staff');

        $messages = collect($this->withToken(Jwt::encode(['user_id' => $user->id]))->getJson('/api/site-status')->json('announcements'))->pluck('message');
        $this->assertEquals(['Pour les connectés'], $messages->all());
    }

    public function test_admin_creates_edits_toggles_and_deletes(): void
    {
        $admin = $this->createUser(['global_role' => 'admin']);

        $this->actingAs($admin)->post('/admin/announcements/create', [
            'type' => 'warning', 'audience' => 'all', 'title' => 'Panne', 'message' => 'Lenteurs possibles',
            'starts_at' => '', 'ends_at' => '', 'dismissible' => '1', 'is_active' => '1',
        ])->assertRedirect('/admin/announcements');

        $id = (int) DB::table('announcements')->value('id');
        $this->actingAs($admin)->get('/spaces')->assertSee('Lenteurs possibles');

        $this->actingAs($admin)->post("/admin/announcements/{$id}/edit", [
            'type' => 'warning', 'audience' => 'all', 'message' => 'Résolu', 'starts_at' => '', 'ends_at' => '', 'is_active' => '1',
        ])->assertRedirect('/admin/announcements');
        $this->assertSame(0, (int) DB::table('announcements')->where('id', $id)->value('dismissible'));
        $this->actingAs($admin)->get('/spaces')->assertSee('Résolu');

        $this->actingAs($admin)->post("/admin/announcements/{$id}/toggle")->assertRedirect('/admin/announcements');
        $this->actingAs($admin)->get('/spaces')->assertDontSee('Résolu');

        $this->actingAs($admin)->get('/admin/announcements')->assertOk()->assertSee('Désactivée');

        $this->actingAs($admin)->post("/admin/announcements/{$id}/delete")->assertRedirect('/admin/announcements');
        $this->assertSame(0, DB::table('announcements')->count());
        $this->assertDatabaseHas('activity_logs', ['action' => 'announcement.create']);
    }

    public function test_invalid_link_and_dates_are_rejected(): void
    {
        $admin = $this->createUser(['global_role' => 'admin']);

        $this->actingAs($admin)->post('/admin/announcements/create', [
            'type' => 'info', 'audience' => 'all', 'message' => 'X', 'link_url' => 'javascript:alert(1)',
        ])->assertRedirect('/admin/announcements/create');
        $this->actingAs($admin)->post('/admin/announcements/create', [
            'type' => 'info', 'audience' => 'all', 'message' => 'X',
            'starts_at' => '2027-01-02T10:00', 'ends_at' => '2027-01-01T10:00',
        ])->assertRedirect('/admin/announcements/create');

        $this->assertSame(0, DB::table('announcements')->count());
    }

    public function test_moderator_cannot_manage_announcements(): void
    {
        $moderator = $this->createUser(['global_role' => 'moderator']);

        $this->actingAs($moderator)->get('/admin/announcements')->assertRedirect('/');
        $this->actingAs($moderator)->post('/admin/announcements/create', ['type' => 'info', 'audience' => 'all', 'message' => 'X'])
            ->assertRedirect('/');
        $this->assertSame(0, DB::table('announcements')->count());
    }
}
