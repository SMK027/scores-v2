<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\User;
use App\Security\SecurityKeys;
use App\Security\Totp;
use App\Security\TwoFactor;
use BaconQrCode\Renderer\Image\SvgImageBackEnd;
use BaconQrCode\Renderer\ImageRenderer;
use BaconQrCode\Renderer\RendererStyle\RendererStyle;
use BaconQrCode\Writer;

/**
 * Page « Sécurité du compte » : application d'authentification (TOTP), codes de secours et
 * clés de sécurité physiques. Toute suppression demande le mot de passe ; un compte pour qui
 * la double authentification est obligatoire ne peut pas retirer son dernier facteur.
 */
class TwoFactorController extends Controller
{
    /** @return array<string, mixed> */
    private function user(): array
    {
        $this->requireAuth();

        return (array) (new User())->findRow((int) $this->getCurrentUserId());
    }

    private function back(string $anchor = ''): never
    {
        $this->redirect('/profile/security' . $anchor);
    }

    /** @param array<string, mixed> $user */
    private function requirePassword(array $user): void
    {
        $password = (string) ($this->request()->post('password') ?? '');
        if ($password === '' || !password_verify($password, (string) $user['password_hash'])) {
            $this->setFlash('danger', 'Mot de passe incorrect.');
            $this->back();
        }
    }

    /**
     * Refuse le retrait du dernier facteur quand la double authentification est obligatoire.
     *
     * @param array<string, mixed> $user
     */
    private function guardLastFactor(array $user, string $removing): void
    {
        if (!TwoFactor::isRequiredFor($user['global_role'] ?? null)) {
            return;
        }
        $status = TwoFactor::status((int) $user['id']);
        $remaining = ($removing === 'totp' ? 0 : (int) $status['totp']) + $status['keys'] - ($removing === 'key' ? 1 : 0);
        if ($remaining < 1) {
            $this->setFlash('danger', 'La double authentification est obligatoire pour votre rôle : ajoutez un autre facteur avant de retirer celui-ci.');
            $this->back();
        }
    }

    public function show()
    {
        $user = $this->user();
        $userId = (int) $user['id'];
        $status = TwoFactor::status($userId);
        $setup = null;
        if (!$status['totp'] && $this->request()->query('setup') === 'totp') {
            $secret = TwoFactor::pendingSecret($userId);
            $uri = Totp::uri($secret, (string) $user['email'], 'Scores');
            $svg = (new Writer(new ImageRenderer(new RendererStyle(220, 1), new SvgImageBackEnd())))->writeString($uri);
            $setup = ['secret' => trim(chunk_split($secret, 4, ' ')), 'qr' => $svg];
        }

        return $this->render('profile/security', [
            'title'         => 'Sécurité du compte',
            'status'        => $status,
            'required'      => TwoFactor::isRequiredFor($user['global_role'] ?? null),
            'keys'          => SecurityKeys::forUser($userId),
            'setup'         => $setup,
            'recoveryCodes' => session()->pull('two_factor.recovery_codes'),
        ]);
    }

    public function confirmTotp()
    {
        $user = $this->user();
        if (!TwoFactor::confirmTotp((int) $user['id'], (string) ($this->request()->post('code') ?? ''))) {
            $this->setFlash('danger', 'Code incorrect : vérifiez l\'heure de votre téléphone et saisissez le code affiché.');
            $this->redirect('/profile/security?setup=totp#totp');
        }
        ActivityLog::logAuth('two_factor.totp_enabled', (int) $user['id']);
        if (TwoFactor::status((int) $user['id'])['recovery_left'] === 0) {
            session()->put('two_factor.recovery_codes', TwoFactor::regenerateRecoveryCodes((int) $user['id']));
        }
        $this->setFlash('success', 'Application d\'authentification activée.');
        $this->back('#recovery');
    }

    public function disableTotp()
    {
        $user = $this->user();
        $this->requirePassword($user);
        $this->guardLastFactor($user, 'totp');
        TwoFactor::disableTotp((int) $user['id']);
        ActivityLog::logAuth('two_factor.totp_disabled', (int) $user['id']);
        $this->setFlash('success', 'Application d\'authentification désactivée.');
        $this->back();
    }

    public function regenerateRecovery()
    {
        $user = $this->user();
        $this->requirePassword($user);
        if (!TwoFactor::isEnabled((int) $user['id'])) {
            $this->setFlash('warning', 'Activez d\'abord une application ou une clé de sécurité.');
            $this->back();
        }
        session()->put('two_factor.recovery_codes', TwoFactor::regenerateRecoveryCodes((int) $user['id']));
        ActivityLog::logAuth('two_factor.recovery_regenerated', (int) $user['id']);
        $this->setFlash('success', 'Nouveaux codes de secours générés : les anciens ne fonctionnent plus.');
        $this->back('#recovery');
    }

    public function keyOptions()
    {
        $user = $this->user();

        return response()->json(SecurityKeys::registrationOptions((int) $user['id'], (string) $user['username']));
    }

    public function registerKey()
    {
        $user = $this->user();
        $payload = $this->request()->json()->all();
        try {
            SecurityKeys::register((int) $user['id'], (string) ($payload['name'] ?? ''), $payload);
        } catch (\DomainException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }
        ActivityLog::logAuth('two_factor.key_added', (int) $user['id']);
        if (TwoFactor::status((int) $user['id'])['recovery_left'] === 0) {
            session()->put('two_factor.recovery_codes', TwoFactor::regenerateRecoveryCodes((int) $user['id']));
        }
        $this->setFlash('success', 'Clé de sécurité enregistrée.');

        return response()->json(['success' => true]);
    }

    public function deleteKey(string $kid)
    {
        $user = $this->user();
        $this->requirePassword($user);
        $this->guardLastFactor($user, 'key');
        if (SecurityKeys::delete((int) $user['id'], (int) $kid)) {
            ActivityLog::logAuth('two_factor.key_removed', (int) $user['id']);
            $this->setFlash('success', 'Clé de sécurité retirée.');
        }
        $this->back('#keys');
    }
}
