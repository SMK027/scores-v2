<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Monitoring\ErrorReporter;
use App\Monitoring\HealthCheck;
use App\Monitoring\SlowQueryRecorder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

/**
 * Supervision locale : erreurs regroupées, requêtes lentes, santé, page d'administration, récapitulatif.
 */
class MonitoringTest extends TestCase
{
    use RefreshDatabase;

    public function test_server_errors_are_grouped_and_reopened(): void
    {
        Route::get('/_boom/{id}', fn (string $id) => throw new \RuntimeException("Panne de la partie {$id}"));

        $this->get('/_boom/12')->assertStatus(500);
        $this->get('/_boom/345')->assertStatus(500);

        $this->assertSame(1, DB::table('error_reports')->count(), 'Même erreur, identifiant différent : un seul groupe.');
        $error = DB::table('error_reports')->first();
        $this->assertSame(2, (int) $error->occurrences);
        $this->assertSame('RuntimeException', $error->exception_class);
        $this->assertStringContainsString('/_boom/345', (string) $error->last_url);
        $this->assertStringStartsWith('tests/Feature/MonitoringTest.php', $error->file);

        DB::table('error_reports')->update(['resolved_at' => now()]);
        $this->get('/_boom/7')->assertStatus(500);
        $this->assertNull(DB::table('error_reports')->value('resolved_at'), 'Une erreur résolue qui revient est rouverte.');
    }

    public function test_client_errors_are_not_recorded(): void
    {
        $this->get('/page-qui-n-existe-pas')->assertNotFound();
        $this->assertSame(0, DB::table('error_reports')->count());
    }

    public function test_slow_queries_are_grouped_by_shape(): void
    {
        SlowQueryRecorder::record('select * from games where id = 12 and name = \'a\'', 1500.4);
        SlowQueryRecorder::record('select * from games where id = 99 and name = \'b\'', 2500);
        SlowQueryRecorder::record('select * from rounds where id in (1, 2, 3)', 1200);

        $this->assertSame(2, DB::table('slow_queries')->count());
        $games = DB::table('slow_queries')->where('sql_pattern', 'like', '%games%')->first();
        $this->assertSame('select * from games where id = ? and name = ?', $games->sql_pattern);
        $this->assertSame(2, (int) $games->occurrences);
        $this->assertSame(2500, (int) $games->max_ms);
        $this->assertSame(4000, (int) $games->total_ms);
        $this->assertSame('select * from rounds where id in (?…)', DB::table('slow_queries')->where('sql_pattern', 'like', '%rounds%')->value('sql_pattern'));
    }

    public function test_health_endpoint_reports_each_service(): void
    {
        Cache::forever(HealthCheck::SCHEDULER_KEY, time());
        $this->getJson('/api/health')->assertOk()
            ->assertJsonPath('checks.database.status', 'ok')
            ->assertJsonPath('checks.scheduler.status', 'ok')
            ->assertJsonStructure(['status', 'checks' => ['database', 'realtime', 'scheduler', 'disk']]);

        Cache::forever(HealthCheck::SCHEDULER_KEY, time() - 3600);
        $this->getJson('/api/health')->assertOk()->assertJsonPath('checks.scheduler.status', 'warn');

        $this->get('/up')->assertOk();
    }

    public function test_admin_page_and_actions(): void
    {
        $admin = $this->createUser(['global_role' => 'admin']);
        ErrorReporter::record(new \LogicException('Erreur de test'));
        $id = (int) DB::table('error_reports')->value('id');

        $this->actingAs($this->createUser())->get('/admin/monitoring')->assertRedirect();

        $this->actingAs($admin)->get('/admin/monitoring')->assertOk()->assertSee('Santé des services')->assertSee('LogicException');
        $this->actingAs($admin)->get('/admin/monitoring/errors/' . $id)->assertOk()->assertSee('Erreur de test')->assertSee('Pile d');
        $this->actingAs($admin)->get('/admin/monitoring?tab=slow')->assertOk()->assertSee('Aucune requête lente');

        $this->actingAs($admin)->post('/admin/monitoring/errors/' . $id . '/resolve')->assertRedirect('/admin/monitoring');
        $this->assertNotNull(DB::table('error_reports')->value('resolved_at'));
        $this->actingAs($admin)->get('/admin/monitoring?tab=resolved')->assertOk()->assertSee('LogicException');
    }

    public function test_digest_mails_superadmins_once_and_purges_old_entries(): void
    {
        $this->createUser(['global_role' => 'superadmin', 'email' => 'chef@example.com']);
        ErrorReporter::record(new \LogicException('Nouvelle panne'));
        DB::table('error_reports')->insert([
            'fingerprint' => str_repeat('a', 40), 'exception_class' => 'OldException', 'message' => 'vieille', 'file' => 'x.php', 'line' => 1,
            'occurrences' => 1, 'first_seen_at' => now()->subDays(90), 'last_seen_at' => now()->subDays(90), 'resolved_at' => now()->subDays(60),
        ]);

        $sent = [];
        Event::listen(MessageSent::class, function (MessageSent $event) use (&$sent): void {
            $sent[] = $event->message;
        });

        $this->artisan('scores:error-digest')->assertSuccessful();
        $this->assertCount(1, $sent);
        $this->assertStringContainsString('chef@example.com', implode(',', array_map(fn ($a) => $a->getAddress(), $sent[0]->getBcc())));
        $this->assertStringContainsString('Nouvelle panne', (string) $sent[0]->getHtmlBody());
        $this->assertSame(0, DB::table('error_reports')->where('exception_class', 'OldException')->count());

        $this->artisan('scores:error-digest')->assertSuccessful();
        $this->assertCount(1, $sent, 'Rien de nouveau : pas de second email.');
    }
}
