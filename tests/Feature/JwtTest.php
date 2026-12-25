<?php

namespace Tests\Feature;

use App\Models\MemberCard;
use App\Services\Jwt;
use Tests\TestCase;

class JwtTest extends TestCase
{
    public function test_encode_then_decode(): void
    {
        $token = Jwt::encode(['user_id' => 42, 'username' => 'léo']);
        $payload = Jwt::decode($token);

        $this->assertSame(42, $payload['user_id']);
        $this->assertSame('léo', $payload['username']);
        $this->assertGreaterThan(time(), $payload['exp']);
    }

    public function test_tampered_or_expired_tokens_are_rejected(): void
    {
        $token = Jwt::encode(['user_id' => 1]);
        [$h, , $sig] = explode('.', $token);
        $forged = rtrim(strtr(base64_encode(json_encode(['user_id' => 2, 'exp' => time() + 60])), '+/', '-_'), '=');

        $this->assertNull(Jwt::decode("{$h}.{$forged}.{$sig}"));
        $this->assertNull(Jwt::decode(Jwt::encode(['user_id' => 1], -10)));
        $this->assertNull(Jwt::decode('pas-un-jwt'));
    }

    public function test_token_signed_with_legacy_algorithm_is_accepted(): void
    {
        // Jeton construit comme l'ancienne App\Core\JWT (HMAC-SHA256 sur header.body, base64url).
        $b64 = fn (string $d) => rtrim(strtr(base64_encode($d), '+/', '-_'), '=');
        $header = $b64(json_encode(['alg' => 'HS256', 'typ' => 'JWT']));
        $body = $b64(json_encode(['user_id' => 7, 'iat' => time(), 'exp' => time() + 3600]));
        $sig = $b64(hash_hmac('sha256', "{$header}.{$body}", config('scores.jwt_secret'), true));

        $this->assertSame(7, Jwt::decode("{$header}.{$body}.{$sig}")['user_id']);
    }

    public function test_member_card_signature(): void
    {
        $sig = MemberCard::sign('SC-20260101-ABCDEF12', 3, 1, '2026-01-01 10:00:00');
        $card = ['reference' => 'SC-20260101-ABCDEF12', 'player_id' => 3, 'space_id' => 1, 'created_at' => '2026-01-01 10:00:00', 'signature' => $sig];

        $this->assertTrue(MemberCard::verify($card));
        $this->assertFalse(MemberCard::verify(['player_id' => 4] + $card));
    }
}
