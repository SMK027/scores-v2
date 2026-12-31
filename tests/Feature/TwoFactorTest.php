<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Security\Totp;
use App\Security\TwoFactor;
use App\Services\Jwt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Double authentification : TOTP (RFC 6238), codes de secours, connexion web et API,
 * obligation pour admin et superadmin.
 */
class TwoFactorTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'Secret!Passw0rd';

    private function enableTotp(User $user): string
    {
        $secret = TwoFactor::pendingSecret($user->id);
        $this->assertTrue(TwoFactor::confirmTotp($user->id, Totp::code($secret, Totp::currentStep())));
        // Le pas confirmé est consommé : on repart d'un état où le pas courant est libre.
        DB::table('user_two_factor')->where('user_id', $user->id)->update(['totp_last_step' => Totp::currentStep() - 2]);

        return $secret;
    }

    public function test_totp_matches_rfc_6238_vectors(): void
    {
        // Secret « 12345678901234567890 » de la RFC 6238 (SHA-1), 6 derniers chiffres.
        $secret = Totp::base32Encode('12345678901234567890');
        $this->assertSame('GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ', $secret);
        $this->assertSame('287082', Totp::code($secret, intdiv(59, 30)));
        $this->assertSame('081804', Totp::code($secret, intdiv(1111111109, 30)));
        $this->assertSame('005924', Totp::code($secret, intdiv(1234567890, 30)));

        $this->assertSame(intdiv(59, 30), Totp::verify($secret, '287 082', null, 59 + 30), 'Tolérance d\'un pas et espaces ignorés.');
        $this->assertNull(Totp::verify($secret, '287082', intdiv(59, 30), 59), 'Pas déjà utilisé refusé.');
        $this->assertNull(Totp::verify($secret, '12345a'));
    }

    public function test_setup_page_and_secret_encrypted_at_rest(): void
    {
        $user = $this->createUser();
        $this->actingAs($user)->get('/profile/security?setup=totp')->assertOk()->assertSee('<svg', false)->assertSee('Activer');
        $stored = (string) DB::table('user_two_factor')->where('user_id', $user->id)->value('totp_secret');
        $secret = Crypt::decryptString($stored);
        $this->assertStringNotContainsString($secret, $stored);

        $this->actingAs($user)->post('/profile/security/totp', ['code' => '000000'])->assertRedirect('/profile/security?setup=totp#totp');
        $this->assertFalse(TwoFactor::status($user->id)['totp']);
        $this->actingAs($user)->post('/profile/security/totp', ['code' => Totp::code($secret, Totp::currentStep())])->assertRedirect('/profile/security#recovery');
        $this->assertTrue(TwoFactor::status($user->id)['totp']);

        // Codes de secours affichés une seule fois.
        $page = $this->actingAs($user)->get('/profile/security')->assertOk()->assertSee('Vos codes de secours');
        $this->assertSame(10, preg_match_all('/<code>[0-9A-F]{5}-[0-9A-F]{5}<\/code>/', (string) $page->getContent()));
        $this->actingAs($user)->get('/profile/security')->assertDontSee('Vos codes de secours');
    }

    public function test_web_login_requires_second_factor(): void
    {
        $user = $this->createUser();
        $secret = $this->enableTotp($user);
        $codes = TwoFactor::regenerateRecoveryCodes($user->id);

        $this->post('/login', ['email' => $user->email, 'password' => self::PASSWORD])->assertRedirect('/two-factor');
        $this->assertGuest();
        $this->get('/spaces')->assertRedirect();
        $this->get('/two-factor')->assertOk()->assertSee('Code de votre application');

        $this->post('/two-factor', ['code' => '000000'])->assertRedirect('/two-factor');
        $this->assertGuest();
        $this->post('/two-factor', ['code' => Totp::code($secret, Totp::currentStep())])->assertRedirect('/spaces');
        $this->assertAuthenticatedAs($user);

        // Code de secours : accepté une fois, sans tiret, puis refusé.
        auth()->logout();
        $this->flushSession();
        $this->post('/login', ['email' => $user->email, 'password' => self::PASSWORD]);
        $this->post('/two-factor', ['code' => str_replace('-', '', strtolower($codes[0]))])->assertRedirect('/spaces');
        $this->assertSame(9, TwoFactor::status($user->id)['recovery_left']);
        auth()->logout();
        $this->flushSession();
        $this->post('/login', ['email' => $user->email, 'password' => self::PASSWORD]);
        $this->post('/two-factor', ['code' => $codes[0]])->assertRedirect('/two-factor');
        $this->assertGuest();
    }

    public function test_challenge_expires_and_needs_a_password_step(): void
    {
        $this->get('/two-factor')->assertRedirect('/login');
        $user = $this->createUser();
        $this->enableTotp($user);
        $this->post('/login', ['email' => $user->email, 'password' => self::PASSWORD]);
        $this->travel(6)->minutes();
        $this->post('/two-factor', ['code' => '123456'])->assertRedirect('/login');
    }

    public function test_admins_are_forced_to_enable_and_cannot_remove_last_factor(): void
    {
        config(['scores.two_factor.required' => true]);
        $admin = $this->createUser(['global_role' => 'admin']);
        $moderator = $this->createUser(['global_role' => 'moderator']);

        $this->actingAs($admin)->get('/spaces')->assertRedirect('/profile/security');
        $this->actingAs($admin)->get('/profile/security')->assertOk()->assertSee('Obligatoire pour votre rôle');
        $this->actingAs($moderator)->get('/spaces')->assertOk();

        $this->enableTotp($admin);
        $this->actingAs($admin)->get('/spaces')->assertOk();
        $this->actingAs($admin)->post('/profile/security/totp/disable', ['password' => self::PASSWORD])->assertRedirect('/profile/security');
        $this->assertTrue(TwoFactor::status($admin->id)['totp'], 'Dernier facteur conservé.');

        // Un utilisateur ordinaire peut désactiver, mot de passe requis.
        $user = $this->createUser();
        $this->enableTotp($user);
        $this->actingAs($user)->post('/profile/security/totp/disable', ['password' => 'mauvais']);
        $this->assertTrue(TwoFactor::status($user->id)['totp']);
        $this->actingAs($user)->post('/profile/security/totp/disable', ['password' => self::PASSWORD]);
        $this->assertFalse(TwoFactor::status($user->id)['totp']);
    }

    public function test_api_login_two_steps(): void
    {
        config(['scores.two_factor.required' => true]);
        $admin = $this->createUser(['global_role' => 'admin']);
        $this->postJson('/api/login', ['email' => $admin->email, 'password' => self::PASSWORD])->assertForbidden();

        $secret = $this->enableTotp($admin);
        $response = $this->postJson('/api/login', ['email' => $admin->email, 'password' => self::PASSWORD])
            ->assertOk()->assertJsonPath('two_factor_required', true)->assertJsonMissingPath('token');
        $challenge = (string) $response->json('challenge_token');

        // Le jeton de défi n'ouvre aucun accès.
        $this->withToken($challenge)->getJson('/api/spaces')->assertUnauthorized();

        $this->postJson('/api/login/two-factor', ['challenge_token' => $challenge, 'code' => '000000'])->assertUnauthorized();
        $token = $this->postJson('/api/login/two-factor', ['challenge_token' => $challenge, 'code' => Totp::code($secret, Totp::currentStep())])
            ->assertOk()->json('token');
        $this->assertSame($admin->id, Jwt::decode((string) $token)['user_id'] ?? null);

        $this->postJson('/api/login/two-factor', ['challenge_token' => Jwt::encode(['user_id' => $admin->id]), 'code' => '123456'])->assertUnauthorized();
    }
}
