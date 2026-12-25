<?php

declare(strict_types=1);

namespace App\Services;

/**
 * JSON Web Tokens HS256 de l'API mobile.
 * Format et secret compatibles avec les jetons émis par l'ancienne application.
 */
class Jwt
{
    /**
     * @param  array<string, mixed>  $payload
     * @param  int  $ttl  Durée de validité en secondes (défaut : 30 jours)
     */
    public static function encode(array $payload, int $ttl = 2592000): string
    {
        $header = self::base64url(['alg' => 'HS256', 'typ' => 'JWT']);

        $payload['iat'] = time();
        $payload['exp'] = time() + $ttl;
        $body = self::base64url($payload);

        $signature = self::base64urlRaw(hash_hmac('sha256', "{$header}.{$body}", self::secret(), true));

        return "{$header}.{$body}.{$signature}";
    }

    /**
     * @return array<string, mixed>|null Payload décodé, null si invalide ou expiré
     */
    public static function decode(string $token): ?array
    {
        $parts = explode('.', $token);
        if (count($parts) !== 3) {
            return null;
        }

        [$header, $body, $signature] = $parts;

        $expected = self::base64urlRaw(hash_hmac('sha256', "{$header}.{$body}", self::secret(), true));
        if (! hash_equals($expected, $signature)) {
            return null;
        }

        $payload = json_decode((string) base64_decode(strtr($body, '-_', '+/'), true), true);
        if (! is_array($payload)) {
            return null;
        }

        if (isset($payload['exp']) && $payload['exp'] < time()) {
            return null;
        }

        return $payload;
    }

    private static function secret(): string
    {
        return (string) config('scores.jwt_secret');
    }

    private static function base64url(array $data): string
    {
        return self::base64urlRaw((string) json_encode($data, JSON_UNESCAPED_UNICODE));
    }

    private static function base64urlRaw(string $data): string
    {
        return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
    }
}
