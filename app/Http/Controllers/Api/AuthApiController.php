<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Security\TwoFactor;

use App\Services\Jwt;
use App\Models\User;
use App\Models\UserBan;
use App\Models\IpBan;
use App\Models\LoginAttempt;
use App\Models\LoginLock;
use App\Models\Fail2banConfig;
use App\Models\PasswordPolicy;
use App\Models\ActivityLog;
use App\Models\PushDeviceToken;

/**
 * API d'authentification pour l'application mobile.
 */
class AuthApiController extends ApiController
{
    private User $userModel;

    public function __construct()
    {
        $this->userModel = new User();
    }

    /**
     * POST /api/login
     * Body: { email, password }
     * Retourne un JWT en cas de succès.
     */
    public function login()
    {
        $data = $this->getJsonBody();
        $email = trim($data['email'] ?? '');
        $password = $data['password'] ?? '';
        $clientIp = get_client_ip();

        if (empty($email) || empty($password)) {
            $this->error('Email et mot de passe requis.');
        }

        // Vérifier verrou fail2ban IP
        $lockModel = new LoginLock();
        $ipLock = $lockModel->findActiveByIp($clientIp);
        if ($ipLock) {
            $unlockAt = date('d/m/Y à H:i', strtotime($ipLock['locked_until']));
            $this->error("Connexion verrouillée jusqu'au {$unlockAt}.", 429);
        }

        // Authentification
        $user = $this->userModel->authenticate($email, $password);
        if (!$user) {
            $this->recordFailedAttempt($clientIp, $email);
            $this->error('Email ou mot de passe incorrect.', 401);
        }

        $accountStatus = (string) ($user['account_status'] ?? User::ACCOUNT_STATUS_ACTIVE);
        $isAnonymized = !empty($user['is_anonymized']);
        if ($accountStatus !== User::ACCOUNT_STATUS_ACTIVE || $isAnonymized) {
            $this->error($this->buildAccountAccessDeniedMessage($user), 403);
        }

        // Vérifier verrou fail2ban compte
        $userLock = $lockModel->findActiveByUser((int) $user['id']);
        if ($userLock) {
            $unlockAt = date('d/m/Y à H:i', strtotime($userLock['locked_until']));
            $this->error("Compte verrouillé jusqu'au {$unlockAt}.", 429);
        }

        // Vérifier bans
        $userBanModel = new UserBan();
        $ban = $userBanModel->findActiveBan((int) $user['id']);
        if ($ban) {
            $this->error('Votre compte est banni. Raison : ' . $ban['reason'], 403);
        }

        $ipBanModel = new IpBan();
        $ipBan = $ipBanModel->findActiveBan($clientIp);
        if ($ipBan) {
            $this->error('Votre adresse IP est bannie.', 403);
        }

        // Double authentification : obligatoire pour admin et superadmin (à configurer sur le site),
        // sinon un jeton de défi de 5 minutes, qui n'ouvre aucun accès, attend le code.
        if (TwoFactor::isEnabled((int) $user['id'])) {
            $this->json([
                'success'             => true,
                'two_factor_required' => true,
                'challenge_token'     => Jwt::encode(['two_factor_user' => (int) $user['id'], 'purpose' => 'two_factor'], 300),
            ]);
        }
        if (TwoFactor::isRequiredFor($user['global_role'] ?? null)) {
            $this->error('La double authentification est obligatoire pour votre rôle : activez-la depuis le site (Mon profil › Sécurité du compte), puis reconnectez-vous.', 403);
        }

        $this->issueToken($user, $clientIp);
    }

    /**
     * POST /api/login/two-factor
     * Body: { challenge_token, code } — code de l'application ou code de secours.
     */
    public function loginTwoFactor()
    {
        $data = $this->getJsonBody();
        $clientIp = get_client_ip();
        $payload = Jwt::decode((string) ($data['challenge_token'] ?? ''));
        if (!$payload || ($payload['purpose'] ?? null) !== 'two_factor' || empty($payload['two_factor_user'])) {
            $this->error('Session de connexion expirée : recommencez.', 401);
        }
        $user = $this->userModel->findRow((int) $payload['two_factor_user']);
        $locks = new LoginLock();
        if (!$user || ($user['account_status'] ?? '') !== User::ACCOUNT_STATUS_ACTIVE || $locks->findActiveByUser((int) $user['id']) || $locks->findActiveByIp($clientIp)) {
            $this->error('Connexion impossible pour le moment.', 429);
        }
        if (TwoFactor::verifyCode((int) $user['id'], (string) ($data['code'] ?? '')) === null) {
            $this->recordFailedAttempt($clientIp, (string) $user['email']);
            ActivityLog::logAuth('two_factor.failed', (int) $user['id'], ['api' => true]);
            $this->error('Code incorrect.', 401);
        }

        $this->issueToken($user, $clientIp);
    }

    /** @param array<string, mixed> $user */
    private function issueToken(array $user, string $clientIp): never
    {
        // Succès : effacer tentatives
        $attemptModel = new LoginAttempt();
        $attemptModel->clearByIp($clientIp);
        $attemptModel->clearByUser((int) $user['id']);

        // Générer le JWT
        $token = Jwt::encode([
            'user_id'     => (int) $user['id'],
            'username'    => $user['username'],
            'global_role' => $user['global_role'],
        ]);

        ActivityLog::logAuth('login.success.api', (int) $user['id']);

        $this->json([
            'success' => true,
            'token'   => $token,
            'user'    => [
                'id'          => (int) $user['id'],
                'username'    => $user['username'],
                'email'       => $user['email'],
                'global_role' => $user['global_role'],
                'avatar'      => $user['avatar'] ?? null,
                'bio'         => $user['bio'] ?? null,
            ],
        ]);
    }

    /**
     * POST /api/register
     * Body: { username, email, password, password_confirm }
     */
    public function register()
    {
        $data = $this->getJsonBody();

        $username = trim($data['username'] ?? '');
        $email = trim($data['email'] ?? '');
        $password = $data['password'] ?? '';
        $passwordConfirm = $data['password_confirm'] ?? '';

        $errors = [];

        if (empty($username)) {
            $errors[] = 'Le nom d\'utilisateur est requis.';
        } elseif (strlen($username) < 3 || strlen($username) > 50) {
            $errors[] = 'Le nom d\'utilisateur doit contenir entre 3 et 50 caractères.';
        } elseif (!preg_match('/^[a-zA-Z0-9_-]+$/', $username)) {
            $errors[] = 'Le nom d\'utilisateur ne peut contenir que des lettres, chiffres, tirets et underscores.';
        }

        if (empty($email)) {
            $errors[] = 'L\'email est requis.';
        } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'Adresse email invalide.';
        }

        if (empty($password)) {
            $errors[] = 'Le mot de passe est requis.';
        } else {
            $policyModel = new PasswordPolicy();
            $policyErrors = $policyModel->validate($password);
            $errors = array_merge($errors, $policyErrors);
        }

        if ($password !== $passwordConfirm) {
            $errors[] = 'Les mots de passe ne correspondent pas.';
        }

        if (empty($errors)) {
            if ($this->userModel->findByUsername($username)) {
                $errors[] = 'Ce nom d\'utilisateur est déjà pris.';
            }
            if ($this->userModel->findByEmail($email)) {
                $errors[] = 'Cette adresse email est déjà utilisée.';
            }
        }

        if (!empty($errors)) {
            $this->json(['success' => false, 'errors' => $errors], 422);
            return;
        }

        $userId = $this->userModel->register($username, $email, $password);
        $user = $this->userModel->findRow($userId);

        $token = Jwt::encode([
            'user_id'     => $userId,
            'username'    => $user['username'],
            'global_role' => $user['global_role'],
        ]);

        ActivityLog::logAuth('register.api', $userId);

        $this->json([
            'success' => true,
            'token'   => $token,
            'user'    => [
                'id'          => $userId,
                'username'    => $user['username'],
                'email'       => $user['email'],
                'global_role' => $user['global_role'],
                'avatar'      => $user['avatar'] ?? null,
                'bio'         => $user['bio'] ?? null,
            ],
        ], 201);
    }

    /**
     * GET /api/me — Retourne le profil de l'utilisateur connecté.
     */
    public function me()
    {
        $this->requireAuth();

        $user = $this->userModel->findRow($this->userId);
        if (!$user) {
            $this->error('Utilisateur introuvable.', 404);
        }

        $this->json([
            'success' => true,
            'user'    => [
                'id'          => (int) $user['id'],
                'username'    => $user['username'],
                'email'       => $user['email'],
                'global_role' => $user['global_role'],
                'avatar'      => $user['avatar'] ?? null,
                'bio'         => $user['bio'] ?? null,
                'created_at'  => $user['created_at'],
            ],
        ]);
    }

    /**
     * POST /api/refresh-token — Renouvelle le JWT de l'utilisateur connecté.
     */
    public function refreshToken()
    {
        $this->requireAuth();

        $user = $this->userModel->findRow($this->userId);
        if (!$user) {
            $this->error('Utilisateur introuvable.', 404);
        }

        $token = Jwt::encode([
            'user_id'     => (int) $user['id'],
            'username'    => $user['username'],
            'global_role' => $user['global_role'],
        ]);

        $this->json([
            'success' => true,
            'token'   => $token,
            'user'    => [
                'id'          => (int) $user['id'],
                'username'    => $user['username'],
                'email'       => $user['email'],
                'global_role' => $user['global_role'],
                'avatar'      => $user['avatar'] ?? null,
                'bio'         => $user['bio'] ?? null,
                'created_at'  => $user['created_at'] ?? null,
            ],
        ]);
    }

    public function registerPushToken()
    {
        $this->requireAuth();

        $data = $this->getJsonBody();
        $pushToken = trim((string) ($data['token'] ?? ''));
        $platform = trim((string) ($data['platform'] ?? 'unknown'));

        $pushDeviceTokenModel = new PushDeviceToken();
        if ($pushToken === '' || !$pushDeviceTokenModel->isValidExpoPushToken($pushToken)) {
            $this->error('Token push invalide.', 422);
        }

        $pushDeviceTokenModel->upsertForUser($this->userId, $pushToken, $platform);

        $this->json(['success' => true]);
    }

    public function unregisterPushToken()
    {
        $this->requireAuth();

        $data = $this->getJsonBody();
        $pushToken = trim((string) ($data['token'] ?? ''));
        if ($pushToken === '') {
            $this->json(['success' => true]);
        }

        (new PushDeviceToken())->deleteForUser($this->userId, $pushToken);

        $this->json(['success' => true]);
    }

    /**
     * Enregistre une tentative échouée et déclenche fail2ban si nécessaire.
     */
    private function recordFailedAttempt(string $clientIp, ?string $email): void
    {
        $f2bConfig = new Fail2banConfig();
        if (!$f2bConfig->isEnabled()) {
            return;
        }

        $attemptModel = new LoginAttempt();
        $targetUser = $email ? $this->userModel->findByEmail($email) : null;

        $attemptModel->record($clientIp, $email, $targetUser ? (int) $targetUser['id'] : null);

        $maxAttempts   = $f2bConfig->getInt('max_attempts');
        $windowMinutes = $f2bConfig->getInt('window_minutes');
        $banDuration   = $f2bConfig->getInt('ban_duration');
        $banIp         = $f2bConfig->getBool('ban_ip');
        $banAccount    = $f2bConfig->getBool('ban_account');
        $exemptStaff   = $f2bConfig->getBool('exempt_staff');

        $ipAttempts = $attemptModel->countRecentByIp($clientIp, $windowMinutes);

        if ($ipAttempts >= $maxAttempts) {
            $lockedUntil = (new \DateTime())->modify("+{$banDuration} minutes")->format('Y-m-d H:i:s');
            $reason = "Fail2ban API : {$maxAttempts} tentatives en {$windowMinutes} min.";

            $lockModel = new LoginLock();

            if ($banIp && !$lockModel->findActiveByIp($clientIp)) {
                $lockModel->lockIp($clientIp, $lockedUntil, $reason);
            }

            if ($banAccount && $targetUser) {
                $isStaff = in_array($targetUser['global_role'], ['moderator', 'admin', 'superadmin'], true);
                if ((!$isStaff || !$exemptStaff) && !$lockModel->findActiveByUser((int) $targetUser['id'])) {
                    $lockModel->lockUser((int) $targetUser['id'], $lockedUntil, $reason);
                }
            }

            $attemptModel->clearByIp($clientIp);
            if ($targetUser) {
                $attemptModel->clearByUser((int) $targetUser['id']);
            }
        }
    }

    /**
     * Message API lorsque l'accès au compte est suspendu.
     */
    private function buildAccountAccessDeniedMessage(array $user): string
    {
        $status = (string) ($user['account_status'] ?? User::ACCOUNT_STATUS_ACTIVE);
        if ($status === User::ACCOUNT_STATUS_PENDING_DELETION) {
            return 'Votre compte est désactivé suite à une demande de suppression.';
        }
        return 'Ce compte est définitivement suspendu et anonymisé.';
    }
}
