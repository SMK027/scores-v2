<?php

namespace Tests\Feature;

use App\Http\Middleware\RestoreRememberedLogin;
use App\Http\Middleware\VerifyCsrfToken;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    public function test_login_page_is_displayed(): void
    {
        $this->get('/login')->assertOk()->assertSee('name="password"', false);
    }

    public function test_user_can_login_and_logout(): void
    {
        $user = $this->createUser();

        $this->post('/login', ['email' => $user->email, 'password' => 'Secret!Passw0rd'])
            ->assertRedirect('/spaces');
        $this->assertAuthenticatedAs($user);
        $this->get('/spaces')->assertOk();

        $this->get('/logout')->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_login_with_gmail_alias_matches_normalized_email(): void
    {
        $user = $this->createUser(['email' => 'jean.dupont@gmail.com']);

        $this->post('/login', ['email' => 'JeanDupont+jeux@gmail.com', 'password' => 'Secret!Passw0rd'])
            ->assertRedirect('/spaces');
        $this->assertAuthenticatedAs($user);
    }

    public function test_wrong_password_is_rejected(): void
    {
        $user = $this->createUser();

        $this->post('/login', ['email' => $user->email, 'password' => 'mauvais'])->assertRedirect('/login');
        $this->assertGuest();
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get('/spaces')->assertRedirect('/login');
        $this->get('/admin')->assertRedirect('/login');
    }

    public function test_remember_me_cookie_restores_session(): void
    {
        $user = $this->createUser();

        $response = $this->post('/login', ['email' => $user->email, 'password' => 'Secret!Passw0rd', 'remember_me' => '1']);
        $cookie = collect($response->headers->getCookies())->first(fn ($c) => $c->getName() === RestoreRememberedLogin::COOKIE);
        $this->assertNotNull($cookie);
        $this->assertSame(1, DB::table('remember_tokens')->where('user_id', $user->id)->count());

        auth()->guard('web')->logout();
        $this->flushSession();

        $this->withUnencryptedCookie(RestoreRememberedLogin::COOKIE, $cookie->getValue())
            ->get('/spaces')
            ->assertOk();
        $this->assertAuthenticatedAs($user);
    }

    public function test_cookies_are_secure_when_configured(): void
    {
        config(['session.secure' => true]);
        $user = $this->createUser();

        $response = $this->post('/login', ['email' => $user->email, 'password' => 'Secret!Passw0rd', 'remember_me' => '1']);

        foreach ($response->headers->getCookies() as $cookie) {
            $this->assertTrue($cookie->isSecure(), $cookie->getName() . ' devrait être Secure');
        }
        $this->assertNotEmpty($response->headers->getCookies());
    }

    public function test_csrf_middleware_accepts_legacy_field_name(): void
    {
        $middleware = $this->app->make(VerifyCsrfToken::class);
        $read = (new \ReflectionMethod($middleware, 'getTokenFromRequest'))->getClosure($middleware);

        $this->assertSame('abc', $read(Request::create('/x', 'POST', ['csrf_token' => 'abc'])));
        $this->assertSame('def', $read(Request::create('/x', 'POST', ['_token' => 'def'])));
    }

    public function test_suspended_account_is_logged_out(): void
    {
        $user = $this->createUser(['account_status' => 'suspended']);

        $this->actingAs($user)->get('/spaces')->assertRedirect('/login');
        $this->assertGuest();
    }
}
