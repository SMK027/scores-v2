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
