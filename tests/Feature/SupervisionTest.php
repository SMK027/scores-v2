<?php

namespace Tests\Feature;

use App\Support\Maintenance;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LeoFranz\SupervisionClient\Facades\Supervision;
use LeoFranz\SupervisionClient\Http\PendingSupervision;
use Tests\TestCase;

/**
 * Opérations sensibles soumises à la validation d'un superviseur (leofranz/supervision-client).
 * phpunit.xml désactive la supervision pour le reste de la suite : on la réactive ici.
 */
class SupervisionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['supervision.enabled' => true]);
        Supervision::fake(['0042' => ['site.maintenance', 'moderation.impersonation_action']]);
    }

    private function enableMaintenancePayload(): array
    {
        return ['action' => 'enable', 'message' => 'Migration', 'starts_at' => '', 'ends_at' => ''];
    }

    public function test_sensitive_operation_redirects_to_validation_page(): void
    {
        $admin = $this->createUser(['global_role' => 'admin']);

        $response = $this->actingAs($admin)->post('/admin/maintenance', $this->enableMaintenancePayload());

        $response->assertRedirectContains('/supervision/validation/');
        $this->assertFalse(Maintenance::active());

        $this->actingAs($admin)->get($response->headers->get('Location'))
            ->assertOk()
            ->assertSee('Activer ou désactiver le mode maintenance');
    }

    public function test_validation_page_replays_operation_once_granted(): void
    {
        $admin = $this->createUser(['global_role' => 'admin']);
        $location = $this->actingAs($admin)->post('/admin/maintenance', $this->enableMaintenancePayload())
            ->headers->get('Location');

        $replay = $this->actingAs($admin)->post($location, ['supervisor_identifier' => '0042', 'supervisor_pin' => '1234'])
            ->assertOk()
            ->assertSee(PendingSupervision::GRANT_FIELD);

        preg_match('/name="' . PendingSupervision::GRANT_FIELD . '" value="([^"]+)"/', $replay->getContent(), $m);
        $this->assertNotEmpty($m[1] ?? null);

        $this->actingAs($admin)->post('/admin/maintenance', $this->enableMaintenancePayload() + [PendingSupervision::GRANT_FIELD => $m[1]])
            ->assertRedirect('/admin/maintenance');
        $this->assertTrue(Maintenance::active());

        // Jeton à usage unique : rejouer la même requête redemande une validation.
        $this->actingAs($admin)->post('/admin/maintenance', ['action' => 'disable', PendingSupervision::GRANT_FIELD => $m[1]])
            ->assertRedirectContains('/supervision/validation/');
        $this->assertTrue(Maintenance::active());
    }

    public function test_inline_fields_with_unknown_supervisor_are_refused(): void
    {
        $admin = $this->createUser(['global_role' => 'admin']);

        $this->actingAs($admin)->from('/admin/maintenance')
            ->post('/admin/maintenance', $this->enableMaintenancePayload() + ['supervisor_identifier' => '9999', 'supervisor_pin' => '0000'])
            ->assertSessionHasErrors('supervisor_identifier');
        $this->assertFalse(Maintenance::active());

        $this->actingAs($admin)
            ->post('/admin/maintenance', $this->enableMaintenancePayload() + ['supervisor_identifier' => '0042', 'supervisor_pin' => '1234'])
            ->assertRedirect('/admin/maintenance');
        $this->assertTrue(Maintenance::active());
    }

    public function test_supervisor_without_permission_is_refused(): void
    {
        $admin = $this->createUser(['global_role' => 'admin']);

        $this->actingAs($admin)->from('/admin/features')
            ->post('/admin/features', ['supervisor_identifier' => '0042', 'supervisor_pin' => '1234'])
            ->assertSessionHasErrors('supervisor_identifier');
    }

    public function test_json_request_without_fields_gets_422(): void
    {
        $admin = $this->createUser(['global_role' => 'admin']);

        $this->actingAs($admin)->postJson('/admin/maintenance', $this->enableMaintenancePayload())
            ->assertStatus(422)
            ->assertJsonValidationErrors('supervisor_identifier');
    }

    public function test_actions_during_impersonation_require_supervision(): void
    {
        $admin = $this->createUser(['global_role' => 'superadmin', 'username' => 'chef']);
        $user = $this->createUser(['username' => 'cible']);
        $session = ['impersonator_id' => $admin->id, 'impersonator_username' => 'chef', 'impersonator_role' => 'superadmin'];

        // Navigation libre.
        $this->actingAs($user)->withSession($session)->get('/spaces')->assertOk();

        // Modification au nom de l'utilisateur : validation requise.
        $this->actingAs($user)->withSession($session)->post('/profile/notifications', [])
            ->assertRedirectContains('/supervision/validation/');

        // Reprendre son compte reste permis.
        $this->actingAs($user)->withSession($session)->post('/admin/stop-impersonate')
            ->assertRedirect();
    }

    public function test_user_name_reports_impersonator_to_supervisors(): void
    {
        $admin = $this->createUser(['global_role' => 'superadmin', 'username' => 'chef']);
        $user = $this->createUser(['username' => 'cible']);

        $this->assertSame('cible', $user->name);

        $this->actingAs($user)->withSession(['impersonator_id' => $admin->id, 'impersonator_username' => 'chef'])
            ->get('/spaces');
        $this->assertSame('chef (en tant que cible)', $user->name);
    }

    public function test_supervision_can_be_disabled(): void
    {
        config(['supervision.enabled' => false]);
        $admin = $this->createUser(['global_role' => 'admin']);

        $this->actingAs($admin)->post('/admin/maintenance', $this->enableMaintenancePayload())
            ->assertRedirect('/admin/maintenance');
        $this->assertTrue(Maintenance::active());
    }
}
