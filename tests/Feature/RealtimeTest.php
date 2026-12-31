<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Events\LiveChannelChanged;
use App\Models\Lobby;
use App\Models\Notification;
use App\Realtime\Realtime;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Tests\TestCase;

/**
 * Signaux temps réel : regroupement par canal, envoi en fin de requête, droits des canaux privés.
 */
class RealtimeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        config(['scores.realtime.enabled' => true, 'scores.realtime.key' => 'k', 'scores.realtime.host' => 'ws.test', 'scores.realtime.port' => 443, 'scores.realtime.scheme' => 'https']);
    }

    public function test_signals_are_grouped_per_channel_and_sent_on_flush(): void
    {
        Event::fake([LiveChannelChanged::class]);
        $user = $this->createUser();

        (new Notification())->createForUser($user->id, 'info', 'A', 'a');
        (new Notification())->createForUser($user->id, 'info', 'B', 'b');
        $this->assertSame(['user.' . $user->id => 'notification'], Realtime::pending());
        Event::assertNotDispatched(LiveChannelChanged::class);

        Realtime::flush();
        Event::assertDispatchedTimes(LiveChannelChanged::class, 1);
        Event::assertDispatched(LiveChannelChanged::class, fn ($e) => $e->broadcastOn()->name === 'private-user.' . $user->id);
        $this->assertSame([], Realtime::pending());
    }

    public function test_lobby_changes_signal_the_lobby_channel(): void
    {
        $user = $this->createUser();
        $spaceId = DB::table('spaces')->insertGetId(['name' => 'Club', 'created_by' => $user->id]);
        $lobby = new Lobby();
        $lobbyId = $lobby->createLobby($spaceId, $user->id, 'Salon', 'morpion', []);
        Realtime::flush();

        $other = $this->createUser();
        $lobby->addMember($lobbyId, $other->id);
        $this->assertArrayHasKey('lobby.' . $lobbyId, Realtime::pending());
        Realtime::flush();
    }

    public function test_disabled_realtime_queues_nothing(): void
    {
        config(['scores.realtime.enabled' => false]);
        (new Notification())->createForUser($this->createUser()->id, 'info', 'A', 'a');
        $this->assertSame([], Realtime::pending());
        $this->assertNull(Realtime::clientConfig());
    }

    public function test_private_channel_authorization(): void
    {
        config(['broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'k', 'broadcasting.connections.reverb.secret' => 's', 'broadcasting.connections.reverb.app_id' => '1']);
        // Les canaux sont déclarés au démarrage sur le driver par défaut (null sans .env Reverb, en CI) :
        // les redéclarer sur le driver reverb configuré ci-dessus.
        require base_path('routes/channels.php');
        $member = $this->createUser();
        $outsider = $this->createUser();
        $spaceId = DB::table('spaces')->insertGetId(['name' => 'Club', 'created_by' => $member->id]);
        DB::table('space_members')->insert(['space_id' => $spaceId, 'user_id' => $member->id, 'role' => 'member']);
        $lobbyId = (new Lobby())->createLobby($spaceId, $member->id, 'Salon', 'morpion', []);
        Realtime::flush();

        $auth = fn ($user, string $channel) => $this->actingAs($user)->postJson('/broadcasting/auth', ['socket_id' => '1.1', 'channel_name' => $channel]);

        $auth($member, 'private-user.' . $member->id)->assertOk()->assertJsonStructure(['auth']);
        $auth($member, 'private-user.' . $outsider->id)->assertForbidden();
        $auth($member, 'private-lobby.' . $lobbyId)->assertOk();
        $auth($outsider, 'private-lobby.' . $lobbyId)->assertForbidden();
    }

    public function test_csp_allows_the_socket_origin(): void
    {
        $this->get('/login')->assertHeader('Content-Security-Policy')
            ->assertSee('window.ScoresLiveConfig = {"key":"k"', false);
        $this->assertStringContainsString('wss://ws.test:443', $this->get('/login')->headers->get('Content-Security-Policy'));
    }
}
