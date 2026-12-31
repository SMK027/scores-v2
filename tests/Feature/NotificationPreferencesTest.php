<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Notification;
use App\Models\User;
use App\Services\NotificationPreferences;
use App\Services\Notifier;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

/**
 * Préférences de notification : valeurs par défaut, enregistrement, routage vers l'appli,
 * le push (Expo) et l'email.
 */
class NotificationPreferencesTest extends TestCase
{
    use RefreshDatabase;

    private const TOKEN = 'ExponentPushToken[abcdefghijklmnopqrstuv]';

    private function withDevice(User $user): void
    {
        DB::table('push_device_tokens')->insert(['user_id' => $user->id, 'expo_push_token' => self::TOKEN, 'platform' => 'android']);
    }

    public function test_defaults_only_push_and_email_invitations(): void
    {
        $user = $this->createUser();
        $prefs = NotificationPreferences::forUser($user->id);
        $this->assertSame(['in_app' => true, 'push' => true, 'email' => true], $prefs['space_invite']);
        $this->assertSame(['in_app' => true, 'push' => true, 'email' => true], $prefs['lobby_invite']);
        $this->assertSame(['in_app' => true, 'push' => false, 'email' => false], $prefs['game_completed']);
        $this->assertSame(['in_app' => true, 'push' => false, 'email' => false], NotificationPreferences::channels($user->id, 'unknown.type'));
    }

    public function test_web_form_saves_and_resets_to_defaults(): void
    {
        $user = $this->createUser();
        $this->actingAs($user)->get('/profile/notifications')->assertOk()->assertSee('Fin de partie')->assertDontSee('Tickets de contact');

        // Fin de partie par push uniquement ; invitations d'espace laissées aux valeurs par défaut.
        $this->actingAs($user)->post('/profile/notifications', ['prefs' => [
            'game_completed' => ['push' => '1'],
            'space_invite'   => ['in_app' => '1', 'push' => '1', 'email' => '1'],
            'lobby_invite'   => ['in_app' => '1', 'push' => '1', 'email' => '1'],
            'competition'    => ['in_app' => '1'], 'lobby_activity' => ['in_app' => '1'], 'space_activity' => ['in_app' => '1'],
        ]])->assertRedirect('/profile/notifications');

        $this->assertSame(['in_app' => false, 'push' => true, 'email' => false], NotificationPreferences::forUser($user->id)['game_completed']);
        $this->assertSame(1, DB::table('notification_preferences')->where('user_id', $user->id)->count(), 'Seuls les écarts sont stockés.');
    }

    public function test_routing_respects_channels(): void
    {
        Http::fake(['exp.host/*' => Http::response(['data' => [['status' => 'ok']]])]);
        Mail::fake();
        $user = $this->createUser(['email' => 'joueur@example.test']);
        $this->withDevice($user);

        // Invitation : appli + push + email par défaut.
        (new Notification())->createForUser($user->id, Notification::TYPE_SPACE_INVITE, '🏠 Invitation à un espace', 'Léa vous invite.', '/spaces', ['space_id' => 3]);
        $pending = Notifier::pending();
        $this->assertCount(1, $pending['push']);
        $this->assertSame('Invitation à un espace', $pending['push'][0]['title'], 'Pictogramme retiré du titre du push.');
        $this->assertSame(['space_id' => 3, 'type' => 'space.invite', 'url' => '/spaces'], $pending['push'][0]['data']);
        $this->assertCount(1, $pending['mail']);
        Notifier::flush();
        Http::assertSent(fn ($request) => $request->url() === 'https://exp.host/--/api/v2/push/send' && $request[0]['to'] === self::TOKEN);
        $this->assertSame(1, DB::table('notifications')->where('user_id', $user->id)->count());

        // Activité de salon : appli seulement ; désactivée, rien du tout.
        NotificationPreferences::save($user->id, ['lobby_activity' => ['in_app' => false, 'push' => false, 'email' => false]]);
        $this->assertSame(0, (new Notification())->createForUser($user->id, Notification::TYPE_LOBBY_JOIN, 'Salon', 'Bob a rejoint.'));
        $this->assertSame(['push' => [], 'mail' => []], Notifier::pending());
        $this->assertSame(1, DB::table('notifications')->where('user_id', $user->id)->count());
    }

    public function test_email_skipped_for_unverified_address_and_dead_tokens_forgotten(): void
    {
        Http::fake(['exp.host/*' => Http::response(['data' => [['status' => 'error', 'details' => ['error' => 'DeviceNotRegistered']]]])]);
        $user = $this->createUser(['email' => 'nouveau@example.test', 'email_verification_required' => 1, 'email_verified_at' => null]);
        $this->withDevice($user);

        Mail::fake();
        (new Notification())->createForUser($user->id, Notification::TYPE_LOBBY_INVITE, 'Invitation', 'Partie de Yams.', '/spaces/1/lobbies');
        Notifier::flush();
        Mail::assertNothingOutgoing();
        $this->assertSame(0, DB::table('push_device_tokens')->where('user_id', $user->id)->count(), 'Jeton désinscrit supprimé.');
    }

    public function test_api_reads_and_updates_preferences(): void
    {
        $staff = $this->createUser(['global_role' => 'admin']);
        $token = \App\Services\Jwt::encode(['user_id' => $staff->id]);

        $response = $this->withToken($token)->getJson('/api/profile/notification-preferences')->assertOk();
        $this->assertContains('ticket', array_column($response->json('categories'), 'key'), 'Catégorie réservée au personnel.');

        $this->withToken($token)->putJson('/api/profile/notification-preferences', ['preferences' => [
            'competition' => ['in_app' => true, 'push' => true, 'email' => false],
            'inconnue'    => ['push' => true],
        ]])->assertOk()->assertJsonFragment(['key' => 'competition', 'push' => true]);
        $this->assertTrue(NotificationPreferences::forUser($staff->id)['competition']['push']);
        $this->assertSame(1, DB::table('notification_preferences')->count());
    }
}
