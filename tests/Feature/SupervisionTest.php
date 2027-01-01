<?php

namespace Tests\Feature;

use App\Support\Maintenance;
use App\Support\ScoresSupervisionClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use LeoFranz\SupervisionClient\Facades\Supervision;
use LeoFranz\SupervisionClient\Http\PendingSupervision;
use LeoFranz\SupervisionClient\LocalStore;
use LeoFranz\SupervisionClient\SupervisionClient;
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

    public function test_package_pages_require_login(): void
    {
        $this->get('/supervision/messages')->assertRedirect('/login');
        $this->get('/supervision/mon-compte-superviseur')->assertRedirect('/login');
        $this->post('/supervision/appels', ['location' => 'Ailleurs'])->assertRedirect('/login');
    }

    public function test_dashboard_offers_supervision_tools_and_announcements(): void
    {
        Supervision::fake()->withAnnouncements([['title' => 'Maintenance plateforme', 'body' => 'Ce soir 22 h', 'level' => 'warning']]);
        $admin = $this->createUser(['global_role' => 'admin']);

        $this->actingAs($admin)->get('/admin')
            ->assertOk()
            ->assertSee('Maintenance plateforme')
            ->assertSee('supervision-announcement-warning', false)
            ->assertSee('Activer le mode superviseur')
            ->assertSee(route('supervision.messages'), false)
            ->assertSee(route('supervision.account'), false)
            ->assertSee(route('supervision.calls.store'), false);
    }

    public function test_call_from_dashboard_notifies_supervisors(): void
    {
        $fake = Supervision::fake(['0042' => ['site.maintenance']]);
        $admin = $this->createUser(['global_role' => 'admin']);

        $this->actingAs($admin)->post('/supervision/appels', ['location' => 'Administration Scores', 'message' => 'Besoin d\'aide'])
            ->assertRedirectContains('/supervision/appels/');
        $fake->assertSupervisorCalled('Administration Scores');
    }

    public function test_permanent_mode_validates_operations_without_fields(): void
    {
        Supervision::fake(['0042' => ['supervision.permanent', 'site.maintenance']]);
        $admin = $this->createUser(['global_role' => 'admin']);

        $this->actingAs($admin)->post('/supervision/mode-permanent', ['supervisor_identifier' => '0042', 'supervisor_pin' => '1234'])
            ->assertRedirect()
            ->assertSessionHasNoErrors();

        // Bandeau rappelé sur les pages d'administration, pas ailleurs.
        $this->actingAs($admin)->get('/admin/maintenance')->assertOk()->assertSee('data-supervision-permanent', false);
        $this->actingAs($admin)->get('/spaces')->assertOk()->assertDontSee('data-supervision-permanent', false);

        $this->actingAs($admin)->post('/admin/maintenance', $this->enableMaintenancePayload())
            ->assertRedirect('/admin/maintenance');
        $this->assertTrue(Maintenance::active());
    }

    public function test_permanent_mode_requires_permission(): void
    {
        $admin = $this->createUser(['global_role' => 'admin']);

        $this->actingAs($admin)->from('/supervision/mode-permanent')
            ->post('/supervision/mode-permanent', ['supervisor_identifier' => '0042', 'supervisor_pin' => '1234'])
            ->assertSessionHasErrors('supervisor_identifier');
        $this->actingAs($admin)->post('/admin/maintenance', $this->enableMaintenancePayload())
            ->assertRedirectContains('/supervision/validation/');
    }

    public function test_linked_supervisor_cannot_validate_own_operations(): void
    {
        $fake = Supervision::fake(['0042' => ['site.maintenance']]);
        $admin = $this->createUser(['global_role' => 'admin']);
        $this->actingAs($admin);
        $fake->withLinkedAccount('0042'); // compte « user:<id> » de l'administrateur raccordé à 0042

        $this->from('/admin/maintenance')
            ->post('/admin/maintenance', $this->enableMaintenancePayload() + ['supervisor_identifier' => '0042', 'supervisor_pin' => '1234'])
            ->assertSessionHasErrors('supervisor_identifier');
        $this->assertFalse(Maintenance::active());
    }

    public function test_impersonation_reports_staff_account_to_platform(): void
    {
        $this->app->forgetInstance(SupervisionClient::class);
        Supervision::clearResolvedInstances();
        $this->assertInstanceOf(ScoresSupervisionClient::class, app(SupervisionClient::class));

        $client = new ScoresSupervisionClient(config('supervision'), new LocalStore(storage_path('framework/testing/supervision'), 'cle'));
        $admin = $this->createUser(['global_role' => 'superadmin', 'username' => 'chef']);
        $user = $this->createUser(['username' => 'cible']);

        $this->actingAs($user);
        $this->assertSame('user:' . $user->id, $client->currentAccount());

        session()->put('impersonator_id', $admin->id);
        $this->assertSame('user:' . $admin->id, $client->currentAccount());

        config(['supervision.accounts.enabled' => false]);
        $client = new ScoresSupervisionClient(config('supervision'), new LocalStore(storage_path('framework/testing/supervision'), 'cle'));
        $this->assertNull($client->currentAccount());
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
