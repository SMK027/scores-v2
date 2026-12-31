<?php

namespace Tests\Feature;

use App\Services\Jwt;
use App\Support\Maintenance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MaintenanceModeTest extends TestCase
{
    use RefreshDatabase;

    public function test_site_is_open_by_default(): void
    {
        $this->get('/')->assertOk();
        $this->getJson('/api/site-status')->assertOk()->assertJsonPath('maintenance.active', false);
    }

    public function test_active_maintenance_closes_site_and_api_to_public(): void
    {
        Maintenance::enable('Mise à jour de la base.', null, new \DateTimeImmutable('+2 hours'));
        $user = $this->createUser();

        $this->get('/')->assertStatus(503)->assertSee('Mise à jour de la base.')->assertSee('Retour estimé')
            ->assertHeader('Retry-After');
        $this->actingAs($user)->get('/spaces')->assertStatus(503);

        $this->withToken(Jwt::encode(['user_id' => $user->id]))->getJson('/api/spaces')
            ->assertStatus(503)
            ->assertJsonPath('code', 'maintenance')
            ->assertJsonPath('message', 'Mise à jour de la base.');
    }

    public function test_login_and_site_status_stay_open(): void
    {
        Maintenance::enable(null, null, null);

        $this->get('/login')->assertOk();
        $this->getJson('/api/site-status')->assertOk()
            ->assertJsonPath('maintenance.active', true)
            ->assertJsonPath('maintenance.message', Maintenance::DEFAULT_MESSAGE);
    }

    public function test_global_staff_keeps_access_with_banner(): void
    {
        Maintenance::enable(null, null, null);
        $moderator = $this->createUser(['global_role' => 'moderator']);

        $this->actingAs($moderator)->get('/spaces')->assertOk()->assertSee('Mode maintenance actif');
        $this->withToken(Jwt::encode(['user_id' => $moderator->id]))->getJson('/api/spaces')->assertOk();
    }

    public function test_scheduled_maintenance_shows_banner_until_start(): void
    {
        Maintenance::enable(null, new \DateTimeImmutable('+1 day'), null);

        $this->assertTrue(Maintenance::scheduled());
        $this->get('/')->assertOk()->assertSee('Maintenance prévue le');

        Maintenance::enable(null, new \DateTimeImmutable('-1 minute'), null);
        $this->get('/')->assertStatus(503);
    }

    public function test_admin_enables_and_disables_maintenance(): void
    {
        $admin = $this->createUser(['global_role' => 'admin']);

        $this->actingAs($admin)->get('/admin/maintenance')->assertOk()->assertSee('Le site est ouvert.');
        $this->actingAs($admin)->post('/admin/maintenance', [
            'action' => 'enable', 'message' => 'Migration', 'starts_at' => '', 'ends_at' => now()->addHour()->format('Y-m-d\TH:i'),
        ])->assertRedirect('/admin/maintenance');

        $this->assertTrue(Maintenance::active());
        $this->assertSame('Migration', Maintenance::message());
        $this->assertDatabaseHas('activity_logs', ['action' => 'site.maintenance_on']);

        $this->actingAs($admin)->post('/admin/maintenance', ['action' => 'disable'])->assertRedirect('/admin/maintenance');
        $this->assertFalse(Maintenance::enabled());
    }

    public function test_end_before_start_is_rejected(): void
    {
        $admin = $this->createUser(['global_role' => 'admin']);

        $this->actingAs($admin)->post('/admin/maintenance', [
            'action' => 'enable', 'starts_at' => now()->addDays(2)->format('Y-m-d\TH:i'), 'ends_at' => now()->addDay()->format('Y-m-d\TH:i'),
        ])->assertRedirect('/admin/maintenance');

        $this->assertFalse(Maintenance::enabled());
    }

    public function test_moderator_cannot_change_maintenance(): void
    {
        $moderator = $this->createUser(['global_role' => 'moderator']);

        $this->actingAs($moderator)->post('/admin/maintenance', ['action' => 'enable'])->assertRedirect('/');
        $this->assertFalse(Maintenance::enabled());
    }

    public function test_cli_command_toggles_maintenance(): void
    {
        $this->artisan('scores:maintenance', ['action' => 'on', '--message' => 'Serveur'])->assertSuccessful();
        $this->assertTrue(Maintenance::active());

        $this->artisan('scores:maintenance', ['action' => 'off'])->assertSuccessful();
        $this->assertFalse(Maintenance::enabled());
    }
}
