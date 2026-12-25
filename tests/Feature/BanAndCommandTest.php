<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class BanAndCommandTest extends TestCase
{
    use RefreshDatabase;

    public function test_banned_ip_gets_forbidden_page(): void
    {
        $admin = $this->createUser(['global_role' => 'superadmin']);
        DB::table('ip_bans')->insert(['ip_address' => '10.9.8.7', 'reason' => 'Spam', 'banned_by' => $admin->id, 'expires_at' => null]);

        $this->withServerVariables(['REMOTE_ADDR' => '10.9.8.7'])
            ->get('/login')
            ->assertForbidden()
            ->assertSee('Votre adresse IP est bannie');
    }

    public function test_forwarded_for_is_ignored_from_untrusted_client(): void
    {
        $admin = $this->createUser(['global_role' => 'superadmin']);
        foreach (['203.0.113.5', '198.51.100.9'] as $ip) {
            DB::table('ip_bans')->insert(['ip_address' => $ip, 'reason' => 'Spam', 'banned_by' => $admin->id, 'expires_at' => null]);
        }

        // Un client public banni ne contourne pas le ban avec un faux X-Forwarded-For…
        $this->withServerVariables(['REMOTE_ADDR' => '203.0.113.5', 'HTTP_X_FORWARDED_FOR' => '1.1.1.1'])
            ->get('/login')
            ->assertForbidden();

        // …tandis que l'IP transmise par le proxy Docker (Traefik) est prise en compte.
        $this->withServerVariables(['REMOTE_ADDR' => '172.18.0.2', 'HTTP_X_FORWARDED_FOR' => '198.51.100.9'])
            ->get('/login')
            ->assertForbidden();
        $this->withServerVariables(['REMOTE_ADDR' => '172.18.0.2', 'HTTP_X_FORWARDED_FOR' => '1.1.1.1'])
            ->get('/login')
            ->assertOk();
    }

    public function test_banned_account_is_logged_out(): void
    {
        $user = $this->createUser();
        DB::table('user_bans')->insert(['user_id' => $user->id, 'reason' => 'Triche', 'banned_by' => $user->id, 'expires_at' => null]);

        $this->actingAs($user)->get('/spaces')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_purge_command_deletes_due_spaces_only(): void
    {
        $user = $this->createUser();
        $due = DB::table('spaces')->insertGetId(['name' => 'Échu', 'created_by' => $user->id, 'scheduled_deletion_at' => now()->subHour(), 'deletion_reason' => 'fin']);
        $later = DB::table('spaces')->insertGetId(['name' => 'Futur', 'created_by' => $user->id, 'scheduled_deletion_at' => now()->addDay(), 'deletion_reason' => 'plus tard']);

        $this->artisan('scores:purge-spaces')->assertSuccessful();

        $this->assertNull(DB::table('spaces')->find($due));
        $this->assertNotNull(DB::table('spaces')->find($later));
    }
}
