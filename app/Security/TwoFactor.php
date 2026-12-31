<?php

declare(strict_types=1);

namespace App\Security;

use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

/**
 * État et vérification de la double authentification d'un compte : application TOTP confirmée,
 * codes de secours (usage unique, hachés) et clés de sécurité WebAuthn.
 * Obligatoire pour les rôles globaux admin et superadmin, facultative pour les autres.
 */
final class TwoFactor
{
    public const REQUIRED_ROLES = ['superadmin', 'admin'];

    public const RECOVERY_CODES = 10;

    public static function isRequiredFor(?string $globalRole): bool
    {
        return (bool) config('scores.two_factor.required', true) && in_array($globalRole, self::REQUIRED_ROLES, true);
    }

    /** @return array{totp: bool, keys: int, recovery_left: int} */
    public static function status(int $userId): array
    {
        $row = DB::table('user_two_factor')->where('user_id', $userId)->first();
        $codes = $row !== null && $row->recovery_codes !== null ? json_decode((string) $row->recovery_codes, true) : [];

        return [
            'totp'          => $row !== null && $row->totp_confirmed_at !== null,
            'keys'          => DB::table('webauthn_credentials')->where('user_id', $userId)->count(),
            'recovery_left' => is_array($codes) ? count($codes) : 0,
        ];
    }

    public static function isEnabled(int $userId): bool
    {
        $status = self::status($userId);

        return $status['totp'] || $status['keys'] > 0;
    }

    /** Secret en attente de confirmation (nouveau à chaque appel tant que l'application n'est pas confirmée). */
    public static function pendingSecret(int $userId, bool $renew = false): string
    {
        $row = DB::table('user_two_factor')->where('user_id', $userId)->first();
        if (!$renew && $row !== null && $row->totp_secret !== null && $row->totp_confirmed_at === null) {
            return Crypt::decryptString((string) $row->totp_secret);
        }
        $secret = Totp::generateSecret();
        DB::table('user_two_factor')->upsert(
            ['user_id' => $userId, 'totp_secret' => Crypt::encryptString($secret), 'totp_confirmed_at' => null, 'totp_last_step' => null],
            ['user_id'],
            ['totp_secret', 'totp_confirmed_at', 'totp_last_step']
        );

        return $secret;
    }

    /** Confirme l'application avec un premier code ; retourne false si le code est faux. */
    public static function confirmTotp(int $userId, string $code): bool
    {
        $row = DB::table('user_two_factor')->where('user_id', $userId)->first();
        if ($row === null || $row->totp_secret === null || $row->totp_confirmed_at !== null) {
            return false;
        }
        $step = Totp::verify(Crypt::decryptString((string) $row->totp_secret), $code);
        if ($step === null) {
            return false;
        }
        DB::table('user_two_factor')->where('user_id', $userId)->update(['totp_confirmed_at' => now(), 'totp_last_step' => $step]);

        return true;
    }

    public static function disableTotp(int $userId): void
    {
        DB::table('user_two_factor')->where('user_id', $userId)->update(['totp_secret' => null, 'totp_confirmed_at' => null, 'totp_last_step' => null]);
    }

    /**
     * Nouveaux codes de secours (les précédents cessent de fonctionner), affichés une seule fois.
     *
     * @return list<string>
     */
    public static function regenerateRecoveryCodes(int $userId): array
    {
        $codes = [];
        for ($i = 0; $i < self::RECOVERY_CODES; $i++) {
            $raw = strtoupper(bin2hex(random_bytes(5)));
            $codes[] = substr($raw, 0, 5) . '-' . substr($raw, 5);
        }
        DB::table('user_two_factor')->upsert(
            ['user_id' => $userId, 'recovery_codes' => json_encode(array_map(static fn (string $c): string => password_hash($c, PASSWORD_DEFAULT), $codes))],
            ['user_id'],
            ['recovery_codes']
        );

        return $codes;
    }

    /**
     * Vérifie un code d'application ou de secours (consommé s'il sert).
     *
     * @return 'totp'|'recovery'|null
     */
    public static function verifyCode(int $userId, string $code): ?string
    {
        $row = DB::table('user_two_factor')->where('user_id', $userId)->lockForUpdate()->first();
        if ($row === null) {
            return null;
        }
        $code = strtoupper(trim($code));

        if ($row->totp_confirmed_at !== null && $row->totp_secret !== null) {
            $step = Totp::verify(Crypt::decryptString((string) $row->totp_secret), $code, $row->totp_last_step !== null ? (int) $row->totp_last_step : null);
            if ($step !== null) {
                DB::table('user_two_factor')->where('user_id', $userId)->update(['totp_last_step' => $step]);

                return 'totp';
            }
        }

        $hashes = $row->recovery_codes !== null ? json_decode((string) $row->recovery_codes, true) : [];
        $normalized = strlen($code) === 10 ? substr($code, 0, 5) . '-' . substr($code, 5) : $code;
        foreach (is_array($hashes) ? $hashes : [] as $i => $hash) {
            if (password_verify($normalized, (string) $hash)) {
                unset($hashes[$i]);
                DB::table('user_two_factor')->where('user_id', $userId)->update(['recovery_codes' => json_encode(array_values($hashes))]);

                return 'recovery';
            }
        }

        return null;
    }
}
