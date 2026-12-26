<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Models\UserBan;
use App\Models\IpBan;
use App\Models\PasswordPolicy;
use App\Models\Fail2banConfig;
use App\Models\ActivityLog;

/**
 * Administration — Sécurité : politique de mot de passe, fail2ban, bannissements de comptes et d'adresses IP.
 */
class SecurityController extends AdminController
{
    /**
     * Affiche la page de configuration fail2ban.
     */
    public function fail2ban()
    {
        $this->checkAdminOrSuperAdmin();

        $f2bModel = new Fail2banConfig();
        $config = $f2bModel->getConfig();

        return $this->render('admin/fail2ban', [
            'title'      => 'Configuration Fail2ban',
            'activeMenu' => 'admin',
            'config'     => $config,
        ]);
    }

    /**
     * Met à jour la configuration fail2ban.
     */
    public function updateFail2ban()
    {
        $this->checkAdminOrSuperAdmin();

        $f2bModel = new Fail2banConfig();

        $updates = [
            'enabled'        => isset($this->request()->post()['enabled']) ? '1' : '0',
            'max_attempts'   => (string) max(1, (int) ($this->request()->post()['max_attempts'] ?? 3)),
            'window_minutes' => (string) max(1, (int) ($this->request()->post()['window_minutes'] ?? 15)),
            'ban_duration'   => (string) max(1, (int) ($this->request()->post()['ban_duration'] ?? 30)),
            'ban_ip'         => isset($this->request()->post()['ban_ip']) ? '1' : '0',
            'ban_account'    => isset($this->request()->post()['ban_account']) ? '1' : '0',
            'exempt_staff'   => isset($this->request()->post()['exempt_staff']) ? '1' : '0',
        ];

        $f2bModel->updateAll($updates);

        ActivityLog::logAdmin('fail2ban.update', $this->getCurrentUserId(), null, null, $updates);

        $this->setFlash('success', 'Configuration Fail2ban mise à jour avec succès.');
        $this->redirect('/admin/fail2ban');
    }

    /**
     * Affiche le formulaire de politique de mot de passe.
     */
    public function passwordPolicy()
    {
        $this->checkAdminOrSuperAdmin();

        $policyModel = new PasswordPolicy();
        $settings = $policyModel->getPolicyWithLabels();

        return $this->render('admin/password_policy', [
            'title'      => 'Politique de mot de passe',
            'activeMenu' => 'admin',
            'settings'   => $settings,
        ]);
    }

    /**
     * Met à jour la politique de mot de passe.
     */
    public function updatePasswordPolicy()
    {
        $this->checkAdminOrSuperAdmin();

        $policyModel = new PasswordPolicy();

        $updates = [];

        // min_length
        $minLength = max(1, (int) ($this->request()->post()['min_length'] ?? 8));
        $updates['min_length'] = (string) $minLength;

        // Champs booléens
        $booleanFields = ['require_lowercase', 'require_uppercase', 'require_digit', 'require_special'];
        foreach ($booleanFields as $field) {
            $updates[$field] = isset($this->request()->post()[$field]) ? '1' : '0';
        }

        $policyModel->updateAll($updates);

        ActivityLog::logAdmin('password_policy.update', $this->getCurrentUserId(), null, null, $updates);

        $this->setFlash('success', 'Politique de mot de passe mise à jour avec succès.');
        $this->redirect('/admin/password-policy');
    }

    /**
     * Liste des bannissements de comptes.
     */
    public function userBans()
    {
        $this->checkAdmin();

        $page = max(1, (int) ($this->request()->query()['page'] ?? 1));
        $filter = $this->request()->query()['filter'] ?? 'all';

        $banModel = new UserBan();
        $bans = $banModel->listAll($page, 20, $filter);

        return $this->render('admin/user_bans', [
            'title'      => 'Bannissements de comptes',
            'activeMenu' => 'admin',
            'bans'       => $bans['data'],
            'pagination' => $bans,
            'filter'     => $filter,
        ]);
    }

    /**
     * API JSON : recherche d'utilisateurs pour l'autocomplétion du formulaire de ban.
     */
    public function searchUsersApi()
    {
        $this->checkAdmin();

        $term = trim($this->request()->query()['q'] ?? '');
        if (mb_strlen($term) < 2) {
            $this->json(['results' => []]);
            return;
        }

        $globalRole = current_global_role();
        $includeStaff = ($globalRole === 'superadmin');

        $users = $this->userModel->searchForBan($term, $includeStaff);
        // value / label / hint / badge : format lu par l'auto-complétion (combobox.js).
        $roleLabels = ['admin' => 'Admin', 'moderator' => 'Modérateur'];
        $this->json(['results' => array_map(fn (array $u) => $u + [
            'value' => $u['id'],
            'label' => $u['username'],
            'hint'  => $u['email'],
            'badge' => $roleLabels[$u['global_role']] ?? '',
        ], $users)]);
    }

    /**
     * Formulaire de bannissement d'un compte.
     */
    public function userBanForm()
    {
        $this->checkAdmin();

        $globalRole = current_global_role();

        return $this->render('admin/user_ban_form', [
            'title'        => 'Bannir un compte',
            'activeMenu'   => 'admin',
            'isSuperAdmin' => ($globalRole === 'superadmin'),
        ]);
    }

    /**
     * Traite le bannissement d'un compte.
     */
    public function createUserBan()
    {
        $this->checkAdmin();

        $data = $this->getPostData(['user_id', 'reason', 'duration_type', 'duration_value', 'duration_unit']);
        $globalRole = current_global_role();

        if (empty($data['user_id']) || empty($data['reason'])) {
            $this->setFlash('danger', 'L\'utilisateur et la raison sont requis.');
            $this->redirect('/admin/bans/users/create');
            return;
        }

        $user = $this->userModel->findRow((int) $data['user_id']);
        if (!$user) {
            $this->setFlash('danger', 'Utilisateur introuvable.');
            $this->redirect('/admin/bans/users/create');
            return;
        }

        // Interdire de bannir un superadmin
        if ($user['global_role'] === 'superadmin') {
            $this->setFlash('danger', 'Impossible de bannir un super administrateur.');
            $this->redirect('/admin/bans/users');
            return;
        }

        // Interdire de bannir un admin ou modérateur (sauf par un superadmin)
        if (in_array($user['global_role'], ['admin', 'moderator'], true) && $globalRole !== 'superadmin') {
            $this->setFlash('danger', 'Seuls les super administrateurs peuvent bannir un administrateur ou un modérateur.');
            $this->redirect('/admin/bans/users');
            return;
        }

        $expiresAt = null;
        if ($data['duration_type'] === 'permanent') {
            // Seuls admin et superadmin peuvent bannir des comptes de façon permanente
            if (!in_array($globalRole, ['admin', 'superadmin'], true)) {
                $this->setFlash('danger', 'Seuls les administrateurs peuvent appliquer un bannissement de compte permanent.');
                $this->redirect('/admin/bans/users/create');
                return;
            }
        } else {
            $value = max(1, (int) ($data['duration_value'] ?? 1));
            $unit = $data['duration_unit'] ?? 'hours';
            $validUnits = ['minutes', 'hours', 'days', 'weeks', 'months'];
            if (!in_array($unit, $validUnits, true)) {
                $unit = 'hours';
            }
            $interval = new \DateInterval($this->durationToInterval($value, $unit));
            $expires = new \DateTime();
            $expires->add($interval);
            $expiresAt = $expires->format('Y-m-d H:i:s');
        }

        $banModel = new UserBan();
        $banModel->ban((int) $data['user_id'], $this->getCurrentUserId(), $data['reason'], $expiresAt);

        ActivityLog::logAdmin('user.ban', $this->getCurrentUserId(), 'user', (int) $data['user_id'], ['username' => $user['username'], 'reason' => $data['reason'], 'permanent' => ($expiresAt === null)]);

        // Invalider les sessions de l'utilisateur banni en marquant le ban
        // (la vérification dans index.php le déconnectera à sa prochaine requête)

        $this->setFlash('success', 'L\'utilisateur « ' . e($user['username']) . ' » a été banni.');
        $this->redirect('/admin/bans/users');
    }

    /**
     * Annule un bannissement de compte (admin/superadmin uniquement).
     */
    public function revokeUserBan(string $bid)
    {
        $this->checkAdminOrSuperAdmin();

        $banModel = new UserBan();
        $ban = $banModel->findRow((int) $bid);

        if (!$ban) {
            $this->setFlash('danger', 'Bannissement introuvable.');
            $this->redirect('/admin/bans/users');
            return;
        }

        $banModel->revoke((int) $bid, $this->getCurrentUserId());

        ActivityLog::logAdmin('user.unban', $this->getCurrentUserId(), 'user_ban', (int) $bid);

        $this->setFlash('success', 'Bannissement annulé.');
        $this->redirect('/admin/bans/users');
    }

    /**
     * Liste des bannissements d'IP.
     */
    public function ipBans()
    {
        $this->checkAdmin();

        $page = max(1, (int) ($this->request()->query()['page'] ?? 1));
        $filter = $this->request()->query()['filter'] ?? 'all';

        $banModel = new IpBan();
        $bans = $banModel->listAll($page, 20, $filter);

        return $this->render('admin/ip_bans', [
            'title'      => 'Bannissements d\'IP',
            'activeMenu' => 'admin',
            'bans'       => $bans['data'],
            'pagination' => $bans,
            'filter'     => $filter,
        ]);
    }

    /**
     * Formulaire de bannissement d'IP.
     */
    public function ipBanForm()
    {
        $this->checkAdmin();

        $role = current_global_role();
        $canBanPermanently = in_array($role, ['admin', 'superadmin'], true);

        return $this->render('admin/ip_ban_form', [
            'title'            => 'Bannir une adresse IP',
            'activeMenu'       => 'admin',
            'canBanPermanently' => $canBanPermanently,
        ]);
    }

    /**
     * Traite le bannissement d'une IP.
     */
    public function createIpBan()
    {
        $this->checkAdmin();

        $data = $this->getPostData(['ip_address', 'reason', 'duration_type', 'duration_value', 'duration_unit']);
        $globalRole = current_global_role();

        if (empty($data['ip_address']) || empty($data['reason'])) {
            $this->setFlash('danger', 'L\'adresse IP et la raison sont requises.');
            $this->redirect('/admin/bans/ips/create');
            return;
        }

        if (!filter_var($data['ip_address'], FILTER_VALIDATE_IP)) {
            $this->setFlash('danger', 'Adresse IP invalide.');
            $this->redirect('/admin/bans/ips/create');
            return;
        }

        $expiresAt = null;
        if ($data['duration_type'] === 'permanent') {
            $role = current_global_role();
            if (!in_array($role, ['admin', 'superadmin'], true)) {
                $this->setFlash('danger', 'Les modérateurs ne peuvent pas imposer de bannissement IP permanent. Veuillez choisir une durée limitée.');
                $this->redirect('/admin/bans/ips/create');
                return;
            }
        } else {
            $value = max(1, (int) ($data['duration_value'] ?? 1));
            $unit = $data['duration_unit'] ?? 'hours';
            $validUnits = ['minutes', 'hours', 'days', 'weeks', 'months'];
            if (!in_array($unit, $validUnits, true)) {
                $unit = 'hours';
            }
            $interval = new \DateInterval($this->durationToInterval($value, $unit));
            $expires = new \DateTime();
            $expires->add($interval);
            $expiresAt = $expires->format('Y-m-d H:i:s');
        }

        $banModel = new IpBan();
        $banModel->ban($data['ip_address'], $this->getCurrentUserId(), $data['reason'], $expiresAt);

        ActivityLog::logAdmin('ip.ban', $this->getCurrentUserId(), 'ip', null, ['ip' => $data['ip_address'], 'reason' => $data['reason'], 'permanent' => ($expiresAt === null)]);

        $this->setFlash('success', 'L\'adresse IP « ' . e($data['ip_address']) . ' » a été bannie.');
        $this->redirect('/admin/bans/ips');
    }

    /**
     * Annule un bannissement d'IP (admin/superadmin uniquement).
     */
    public function revokeIpBan(string $bid)
    {
        $this->checkAdminOrSuperAdmin();

        $banModel = new IpBan();
        $ban = $banModel->findRow((int) $bid);

        if (!$ban) {
            $this->setFlash('danger', 'Bannissement introuvable.');
            $this->redirect('/admin/bans/ips');
            return;
        }

        $banModel->revoke((int) $bid, $this->getCurrentUserId());

        ActivityLog::logAdmin('ip.unban', $this->getCurrentUserId(), 'ip_ban', (int) $bid);

        $this->setFlash('success', 'Bannissement d\'IP annulé.');
        $this->redirect('/admin/bans/ips');
    }

    /**
     * Convertit une durée en spécification d'intervalle ISO 8601.
     */
    private function durationToInterval(int $value, string $unit): string
    {
        return match ($unit) {
            'minutes' => "PT{$value}M",
            'hours'   => "PT{$value}H",
            'days'    => "P{$value}D",
            'weeks'   => 'P' . ($value * 7) . 'D',
            'months'  => "P{$value}M",
            default   => "PT{$value}H",
        };
    }
}
