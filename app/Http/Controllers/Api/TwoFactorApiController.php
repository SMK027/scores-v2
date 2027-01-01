<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Models\ActivityLog;
use App\Models\User;
use App\Security\SecurityKeys;
use App\Security\Totp;
use App\Security\TwoFactor;

/**
 * Sécurité du compte depuis l'appli mobile (mêmes règles que TwoFactorController) :
 * application d'authentification, codes de secours et retrait des clés de sécurité.
 * L'enregistrement d'une clé physique (WebAuthn) reste sur le site.
 */
class TwoFactorApiController extends ApiController
{
    /** @return array<string, mixed> */
    private function user(): array
    {
        $this->requireAuth();

        return (array) (new User())->findRow((int) $this->userId);
    }

    /** @param array<string, mixed> $user */
    private function requirePassword(array $user): void
    {
        $password = (string) ($this->getJsonBody()['password'] ?? '');
        if ($password === '' || !password_verify($password, (string) $user['password_hash'])) {
            $this->error('Mot de passe incorrect.', 422);
        }
    }

    /** @param array<string, mixed> $user */
    private function guardLastFactor(array $user, string $removing): void
    {
        if (!TwoFactor::isRequiredFor($user['global_role'] ?? null)) {
            return;
        }
        $status = TwoFactor::status((int) $user['id']);
        $remaining = ($removing === 'totp' ? 0 : (int) $status['totp']) + $status['keys'] - ($removing === 'key' ? 1 : 0);
        if ($remaining < 1) {
            $this->error('La double authentification est obligatoire pour votre rôle : ajoutez un autre facteur avant de retirer celui-ci.', 409);
        }
    }

    /** @param array<string, mixed> $user */
    private function state(array $user, array $extra = []): never
    {
        $userId = (int) $user['id'];
        $this->json([
            'success'  => true,
            'status'   => TwoFactor::status($userId),
            'required' => TwoFactor::isRequiredFor($user['global_role'] ?? null),
            'keys'     => array_map(static fn (array $k): array => ['id' => (int) $k['id'], 'name' => (string) $k['name'], 'created_at' => $k['created_at'], 'last_used_at' => $k['last_used_at']],
                SecurityKeys::forUser($userId)),
        ] + $extra);
    }

    /**
     * GET /api/profile/security
     */
    public function show()
    {
        $this->state($this->user());
    }

    /**
     * POST /api/profile/security/totp/setup — secret en attente et lien otpauth:// à ajouter
     * dans l'application d'authentification.
     */
    public function setupTotp()
    {
        $user = $this->user();
        if (TwoFactor::status((int) $user['id'])['totp']) {
            $this->error('L\'application d\'authentification est déjà activée.', 409);
        }
        $secret = TwoFactor::pendingSecret((int) $user['id']);
        $this->json([
            'success' => true,
            'secret'  => trim(chunk_split($secret, 4, ' ')),
            'uri'     => Totp::uri($secret, (string) $user['email'], 'Scores'),
        ]);
    }

    /**
     * POST /api/profile/security/totp — body { code } ; renvoie les codes de secours s'il n'y en avait pas.
     */
    public function confirmTotp()
    {
        $user = $this->user();
        $userId = (int) $user['id'];
        if (!TwoFactor::confirmTotp($userId, (string) ($this->getJsonBody()['code'] ?? ''))) {
            $this->error('Code incorrect : vérifiez l\'heure de votre téléphone et saisissez le code affiché.', 422);
        }
        ActivityLog::logAuth('two_factor.totp_enabled', $userId);
        $codes = TwoFactor::status($userId)['recovery_left'] === 0 ? TwoFactor::regenerateRecoveryCodes($userId) : null;
        $this->state($user, ['recovery_codes' => $codes]);
    }

    /**
     * POST /api/profile/security/totp/disable — body { password }
     */
    public function disableTotp()
    {
        $user = $this->user();
        $this->requirePassword($user);
        $this->guardLastFactor($user, 'totp');
        TwoFactor::disableTotp((int) $user['id']);
        ActivityLog::logAuth('two_factor.totp_disabled', (int) $user['id']);
        $this->state($user);
    }

    /**
     * POST /api/profile/security/recovery — body { password } ; les anciens codes cessent de fonctionner.
     */
    public function regenerateRecovery()
    {
        $user = $this->user();
        $this->requirePassword($user);
        if (!TwoFactor::isEnabled((int) $user['id'])) {
            $this->error('Activez d\'abord une application ou une clé de sécurité.', 409);
        }
        $codes = TwoFactor::regenerateRecoveryCodes((int) $user['id']);
        ActivityLog::logAuth('two_factor.recovery_regenerated', (int) $user['id']);
        $this->state($user, ['recovery_codes' => $codes]);
    }

    /**
     * POST /api/profile/security/keys/{kid}/delete — body { password }
     */
    public function deleteKey(string $kid)
    {
        $user = $this->user();
        $this->requirePassword($user);
        $this->guardLastFactor($user, 'key');
        if (SecurityKeys::delete((int) $user['id'], (int) $kid)) {
            ActivityLog::logAuth('two_factor.key_removed', (int) $user['id']);
        }
        $this->state($user);
    }
}
