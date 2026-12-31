<?php

declare(strict_types=1);

namespace App\Security;

use Illuminate\Support\Facades\DB;
use lbuchs\WebAuthn\Binary\ByteBuffer;
use lbuchs\WebAuthn\WebAuthn;

/**
 * Clés de sécurité physiques (WebAuthn / FIDO2 : YubiKey, Titan, clé d'accès du téléphone…).
 * Le défi de chaque cérémonie est gardé en session et ne sert qu'une fois.
 */
final class SecurityKeys
{
    private const FORMATS = ['none', 'packed', 'fido-u2f', 'android-key', 'android-safetynet', 'apple', 'tpm'];

    private const SESSION_CHALLENGE = 'webauthn.challenge';

    public static function rpId(): string
    {
        return (string) (parse_url((string) config('app.url'), PHP_URL_HOST) ?: 'localhost');
    }

    private static function server(): WebAuthn
    {
        return new WebAuthn('Scores', self::rpId(), self::FORMATS, true);
    }

    /** @return list<array<string, mixed>> */
    public static function forUser(int $userId): array
    {
        return array_map(static fn ($row): array => (array) $row, DB::table('webauthn_credentials')->where('user_id', $userId)
            ->orderBy('created_at')->get(['id', 'name', 'created_at', 'last_used_at'])->all());
    }

    /** Options pour navigator.credentials.create (binaire en base64url). */
    public static function registrationOptions(int $userId, string $username): object
    {
        $server = self::server();
        $exclude = array_map(static fn (string $id): ByteBuffer => ByteBuffer::fromBase64Url($id),
            DB::table('webauthn_credentials')->where('user_id', $userId)->pluck('credential_id')->all());
        $args = $server->getCreateArgs(pack('N', $userId), $username, $username, 120, false, 'preferred', null, $exclude);
        session()->put(self::SESSION_CHALLENGE, base64_encode($server->getChallenge()->getBinaryString()));

        return $args;
    }

    /**
     * Enregistre la clé créée par le navigateur.
     *
     * @param array<string, mixed> $payload clientDataJSON, attestationObject (base64url)
     *
     * @throws \DomainException
     */
    public static function register(int $userId, string $name, array $payload): void
    {
        $challenge = session()->pull(self::SESSION_CHALLENGE);
        if (!is_string($challenge)) {
            throw new \DomainException('La demande a expiré : recommencez.');
        }
        try {
            $data = self::server()->processCreate(
                self::decode($payload['clientDataJSON'] ?? null),
                self::decode($payload['attestationObject'] ?? null),
                new ByteBuffer((string) base64_decode($challenge, true)),
                false,
                true,
                false
            );
        } catch (\Throwable $e) {
            throw new \DomainException('Clé refusée : ' . $e->getMessage());
        }
        $credentialId = rtrim(strtr(base64_encode($data->credentialId), '+/', '-_'), '=');
        if (DB::table('webauthn_credentials')->where('credential_id', $credentialId)->exists()) {
            throw new \DomainException('Cette clé est déjà enregistrée.');
        }
        DB::table('webauthn_credentials')->insert([
            'user_id'       => $userId,
            'name'          => mb_substr(trim($name) !== '' ? trim($name) : 'Clé de sécurité', 0, 60),
            'credential_id' => $credentialId,
            'public_key'    => (string) $data->credentialPublicKey,
            'sign_count'    => (int) $data->signatureCounter,
        ]);
    }

    /** Options pour navigator.credentials.get limitées aux clés du compte, ou null s'il n'en a pas. */
    public static function authenticationOptions(int $userId): ?object
    {
        $ids = DB::table('webauthn_credentials')->where('user_id', $userId)->pluck('credential_id')->all();
        if ($ids === []) {
            return null;
        }
        $server = self::server();
        $args = $server->getGetArgs(array_map(static fn (string $id): ByteBuffer => ByteBuffer::fromBase64Url($id), $ids), 120, true, true, true, true, true, 'preferred');
        session()->put(self::SESSION_CHALLENGE, base64_encode($server->getChallenge()->getBinaryString()));

        return $args;
    }

    /**
     * Vérifie la signature produite par une clé du compte.
     *
     * @param array<string, mixed> $payload id, clientDataJSON, authenticatorData, signature (base64url)
     */
    public static function verify(int $userId, array $payload): bool
    {
        $challenge = session()->pull(self::SESSION_CHALLENGE);
        $credential = DB::table('webauthn_credentials')->where('user_id', $userId)->where('credential_id', (string) ($payload['id'] ?? ''))->first();
        if (!is_string($challenge) || $credential === null) {
            return false;
        }
        $server = self::server();
        try {
            $server->processGet(
                self::decode($payload['clientDataJSON'] ?? null),
                self::decode($payload['authenticatorData'] ?? null),
                self::decode($payload['signature'] ?? null),
                (string) $credential->public_key,
                new ByteBuffer((string) base64_decode($challenge, true)),
                (int) $credential->sign_count ?: null,
                false
            );
        } catch (\Throwable) {
            return false;
        }
        DB::table('webauthn_credentials')->where('id', $credential->id)->update([
            'sign_count'   => (int) ($server->getSignatureCounter() ?? $credential->sign_count),
            'last_used_at' => now(),
        ]);

        return true;
    }

    public static function delete(int $userId, int $id): bool
    {
        return DB::table('webauthn_credentials')->where('user_id', $userId)->where('id', $id)->delete() > 0;
    }

    private static function decode(mixed $value): string
    {
        if (!is_string($value) || $value === '') {
            throw new \DomainException('Réponse de la clé incomplète.');
        }
        $decoded = base64_decode(strtr($value, '-_', '+/'), true);
        if ($decoded === false) {
            throw new \DomainException('Réponse de la clé illisible.');
        }

        return $decoded;
    }
}
