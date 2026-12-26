<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use Illuminate\Support\Facades\Auth;
use App\Support\SpaceAccess;
use App\Models\User;
use App\Models\PasswordPolicy;
use App\Models\ActivityLog;
use App\Models\PasswordReset;
use App\Services\Mailer;

/**
 * Administration — Gestion des comptes : rôles, restrictions, création, réinitialisation, impersonation.
 */
class UserController extends AdminController
{
    /**
     * Liste des utilisateurs.
     */
    public function users()
    {
        $this->checkAdmin();

        $page = max(1, (int) ($this->request()->query()['page'] ?? 1));
        $perPage = 20;

        $filters = [
            'username' => trim((string) ($this->request()->query()['username'] ?? '')),
            'email' => trim((string) ($this->request()->query()['email'] ?? '')),
            'global_role' => trim((string) ($this->request()->query()['global_role'] ?? '')),
            'created_date' => trim((string) ($this->request()->query()['created_date'] ?? '')),
        ];

        $users = $this->userModel->paginate($page, $perPage, $filters);

        return $this->render('admin/users', [
            'title'      => 'Gestion des utilisateurs',
            'activeMenu' => 'admin',
            'users'      => $users['data'],
            'pagination' => $users,
            'filters'    => $users['filters'] ?? $filters,
        ]);
    }

    /**
     * Suggestions de pseudos pour l'auto-complétion des filtres d'administration.
     * Réponse JSON : [{ value, label, hint }], 20 résultats au plus, les pseudos
     * commençant par la saisie d'abord.
     */
    public function searchUsers()
    {
        $this->checkAdmin();

        $q = trim((string) ($this->request()->query()['q'] ?? ''));
        if ($q === '' || mb_strlen($q) > 100) {
            $this->json([]);
        }

        $like = '%' . addcslashes($q, '\\%_') . '%';
        $prefix = addcslashes($q, '\\%_') . '%';

        $rows = User::query()
            ->select(['id', 'username', 'email', 'global_role'])
            ->where(fn ($w) => $w->where('username', 'like', $like)->orWhere('email', 'like', $like))
            ->orderByRaw('CASE WHEN username LIKE ? THEN 0 ELSE 1 END', [$prefix])
            ->orderBy('username')
            ->limit(20)
            ->get();

        $this->json($rows->map(fn (User $u) => [
            'value' => $u->username,
            'label' => $u->username,
            'hint'  => $u->email,
        ])->values()->all());
    }

    /**
     * Modifier le rôle global d'un utilisateur.
     */
    public function updateUserRole(string $uid)
    {
        $this->checkAdmin();

        if (!SpaceAccess::isSuperAdmin()) {
            $this->setFlash('danger', 'Seul le superadmin peut modifier les rôles.');
            $this->redirect('/admin/users');
            return;
        }


        $user = $this->userModel->findRow((int) $uid);
        if (!$user) {
            $this->setFlash('danger', 'Utilisateur introuvable.');
            $this->redirect('/admin/users');
            return;
        }

        // Ne pas modifier son propre rôle
        if ($user['id'] == $this->getCurrentUserId()) {
            $this->setFlash('warning', 'Vous ne pouvez pas modifier votre propre rôle.');
            $this->redirect('/admin/users');
            return;
        }

        $data = $this->getPostData(['global_role']);
        $role = $data['global_role'];
        $allowed = ['user', 'moderator', 'admin', 'superadmin'];

        if (!in_array($role, $allowed)) {
            $this->setFlash('danger', 'Rôle invalide.');
            $this->redirect('/admin/users');
            return;
        }

        $this->userModel->updateGlobalRole((int) $uid, $role);

        ActivityLog::logAdmin('user.role_update', $this->getCurrentUserId(), 'user', (int) $uid, ['username' => $user['username'], 'new_role' => $role]);

        $this->setFlash('success', "Rôle de {$user['username']} mis à jour : {$role}");
        $this->redirect('/admin/users');
    }

    /**
     * Formulaire de gestion des restrictions d'un utilisateur.
     */
    public function userRestrictions(string $uid)
    {
        $this->checkAdminOrSuperAdmin();

        $user = $this->userModel->findRow((int) $uid);
        if (!$user) {
            $this->setFlash('danger', 'Utilisateur introuvable.');
            $this->redirect('/admin/users');
            return;
        }

        if (in_array((string) ($user['global_role'] ?? 'user'), ['admin', 'superadmin'], true)) {
            $this->setFlash('danger', 'Les restrictions compte ne peuvent pas être appliquées aux administrateurs et super-administrateurs globaux.');
            $this->redirect('/admin/users');
            return;
        }

        $restrictions = $this->userModel->getRestrictions((int) $uid);

        return $this->render('admin/user_restrictions', [
            'title'           => 'Restrictions compte — ' . $user['username'],
            'activeMenu'      => 'admin',
            'targetUser'      => $user,
            'restrictions'    => $restrictions,
            'restrictionKeys' => User::RESTRICTION_KEYS,
        ]);
    }

    /**
     * Enregistre les restrictions d'un utilisateur.
     */
    public function updateUserRestrictions(string $uid)
    {
        $this->checkAdminOrSuperAdmin();

        $user = $this->userModel->findRow((int) $uid);
        if (!$user) {
            $this->setFlash('danger', 'Utilisateur introuvable.');
            $this->redirect('/admin/users');
            return;
        }

        if (in_array((string) ($user['global_role'] ?? 'user'), ['admin', 'superadmin'], true)) {
            $this->setFlash('danger', 'Les restrictions compte ne peuvent pas être appliquées aux administrateurs et super-administrateurs globaux.');
            $this->redirect('/admin/users');
            return;
        }

        if ((int) $user['id'] === (int) $this->getCurrentUserId()) {
            $this->setFlash('danger', 'Vous ne pouvez pas vous auto-restreindre.');
            $this->redirect('/admin/users/' . $uid . '/restrictions');
            return;
        }

        $restrictions = [];
        foreach (array_keys(User::RESTRICTION_KEYS) as $key) {
            if (!empty($this->request()->post()['restrict_' . $key])) {
                $restrictions[$key] = true;
            }
        }

        $reason = trim($this->request()->post()['reason'] ?? '');
        if (!empty($restrictions) && empty($reason)) {
            $this->setFlash('danger', 'Un motif est requis pour appliquer des restrictions.');
            $this->redirect('/admin/users/' . $uid . '/restrictions');
            return;
        }

        $this->userModel->setRestrictions((int) $uid, $restrictions, $reason, $this->getCurrentUserId());

        ActivityLog::logAdmin(
            empty($restrictions) ? 'user.restrictions_removed' : 'user.restrictions_updated',
            $this->getCurrentUserId(),
            'user',
            (int) $uid,
            ['username' => $user['username'], 'restrictions' => $restrictions, 'reason' => $reason]
        );

        $this->setFlash('success', empty($restrictions)
            ? 'Toutes les restrictions compte ont été levées.'
            : 'Restrictions compte mises à jour.'
        );
        $this->redirect('/admin/users/' . $uid . '/restrictions');
    }

    /**
     * Formulaire de demande de réinitialisation admin.
     */
    public function adminResetPasswordForm(string $uid)
    {
        $this->checkAdminOrSuperAdmin();

        $userModel = new User();
        $user = $userModel->findRow((int) $uid);

        if (!$user) {
            $this->setFlash('danger', 'Utilisateur introuvable.');
            $this->redirect('/admin/users');
        }

        if (!empty($user['is_anonymized'])) {
            $this->setFlash('danger', 'Ce compte est anonymisé et ne peut pas être réinitialisé.');
            $this->redirect('/admin/users');
        }

        return $this->render('admin/reset_password', [
            'title'      => 'Réinitialisation de mot de passe',
            'targetUser' => $user,
        ]);
    }

    /**
     * Traite la demande de réinitialisation admin.
     */
    public function adminResetPassword(string $uid)
    {
        $this->checkAdminOrSuperAdmin();

        $userModel = new User();
        $user = $userModel->findRow((int) $uid);

        if (!$user) {
            $this->setFlash('danger', 'Utilisateur introuvable.');
            $this->redirect('/admin/users');
            return;
        }

        if (!empty($user['is_anonymized'])) {
            $this->setFlash('danger', 'Ce compte est anonymisé et ne peut pas être réinitialisé.');
            $this->redirect('/admin/users');
            return;
        }

        $data = $this->getPostData(['duration']);
        $durationMinutes = (int) ($data['duration'] ?? 0);

        // Validation : entre 5 minutes et 3 jours (4320 minutes)
        if ($durationMinutes < 5 || $durationMinutes > 4320) {
            $this->setFlash('danger', 'La durée doit être comprise entre 5 minutes et 3 jours.');
            $this->redirect("/admin/users/{$uid}/reset-password");
            return;
        }

        $resetModel = new PasswordReset();
        $token = $resetModel->createToken($user['id'], $durationMinutes);

        $appUrl = rtrim((string) config('app.url'), '/');
        $resetLink = $appUrl . '/reset-password/' . $token;

        $durationLabel = $this->formatDurationLabel($durationMinutes);

        try {
            $mailer = new Mailer();
            $subject = 'Réinitialisation de votre mot de passe – Scores';
            $body = $this->buildAdminResetEmail($user['username'], $resetLink, $durationLabel);
            $mailer->send($user['email'], $subject, $body);
        } catch (\RuntimeException $e) {
            $this->setFlash('danger', 'Erreur lors de l\'envoi de l\'email.');
            $this->redirect("/admin/users/{$uid}/reset-password");
            return;
        }

        ActivityLog::logAdmin('user.password_reset_sent', $this->getCurrentUserId(), 'user', (int) $uid, [
            'username' => $user['username'],
            'duration' => $durationLabel,
        ]);

        $this->setFlash('success', "Lien de réinitialisation envoyé à {$user['email']} (valide {$durationLabel}).");
        $this->redirect('/admin/users');
    }

    /**
     * Formate une durée en minutes en texte lisible.
     */
    private function formatDurationLabel(int $minutes): string
    {
        if ($minutes < 60) {
            return "{$minutes} minute" . ($minutes > 1 ? 's' : '');
        }
        $hours = intdiv($minutes, 60);
        $remainMinutes = $minutes % 60;
        if ($hours < 24) {
            $label = "{$hours} heure" . ($hours > 1 ? 's' : '');
            if ($remainMinutes > 0) {
                $label .= " {$remainMinutes} min";
            }
            return $label;
        }
        $days = intdiv($hours, 24);
        $remainHours = $hours % 24;
        $label = "{$days} jour" . ($days > 1 ? 's' : '');
        if ($remainHours > 0) {
            $label .= " {$remainHours}h";
        }
        return $label;
    }

    /**
     * Construit l'email HTML de réinitialisation initié par un admin.
     */
    private function buildAdminResetEmail(string $username, string $resetLink, string $durationLabel): string
    {
        return <<<HTML
<!DOCTYPE html>
<html lang="fr">
<head><meta charset="UTF-8"></head>
<body style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px; color: #333;">
    <div style="background: linear-gradient(135deg, #4361ee, #3a0ca3); color: white; padding: 30px; border-radius: 12px 12px 0 0; text-align: center;">
        <h1 style="margin: 0; font-size: 24px;">🎲 Scores</h1>
        <p style="margin: 8px 0 0; opacity: 0.9;">Réinitialisation de mot de passe</p>
    </div>
    <div style="background: #ffffff; padding: 30px; border: 1px solid #e0e0e0; border-top: none; border-radius: 0 0 12px 12px;">
        <p>Bonjour <strong>{$username}</strong>,</p>
        <p>Un administrateur a initié la réinitialisation de votre mot de passe. Cliquez sur le bouton ci-dessous pour choisir un nouveau mot de passe :</p>
        <div style="text-align: center; margin: 30px 0;">
            <a href="{$resetLink}" style="display: inline-block; background: #4361ee; color: white; text-decoration: none; padding: 14px 32px; border-radius: 8px; font-weight: 600; font-size: 16px;">
                Réinitialiser mon mot de passe
            </a>
        </div>
        <p style="color: #666; font-size: 14px;">Ce lien est valable <strong>{$durationLabel}</strong> et ne peut être utilisé qu'une seule fois.</p>
        <p style="color: #666; font-size: 14px;">Si vous n'êtes pas à l'origine de cette demande, contactez un administrateur.</p>
        <hr style="border: none; border-top: 1px solid #eee; margin: 20px 0;">
        <p style="color: #999; font-size: 12px;">Si le bouton ne fonctionne pas, copiez-collez ce lien :<br><a href="{$resetLink}" style="color: #4361ee; word-break: break-all;">{$resetLink}</a></p>
    </div>
</body>
</html>
HTML;
    }

    /**
     * Bypass la vérification email pour un compte (admin/superadmin).
     */
    public function bypassEmailVerification(string $uid)
    {
        $this->checkAdminOrSuperAdmin();

        $user = $this->userModel->findRow((int) $uid);
        if (!$user) {
            $this->setFlash('danger', 'Utilisateur introuvable.');
            $this->redirect('/admin/users');
            return;
        }

        if (!$user['email_verification_required'] || $user['email_verified_at']) {
            $this->setFlash('info', 'L\'email de ce compte est déjà vérifié.');
            $this->redirect('/admin/users');
            return;
        }

        $this->userModel->updateRow((int) $uid, [
            'email_verification_required' => 0,
            'email_verified_at' => date('Y-m-d H:i:s'),
        ]);

        ActivityLog::logAdmin('user.bypass_email_verification', $this->getCurrentUserId(), 'user', (int) $uid, [
            'username' => $user['username'],
            'email'    => $user['email'],
        ]);

        $this->setFlash('success', 'Vérification email bypassée pour ' . $user['username'] . '. L\'utilisateur peut maintenant se connecter.');
        $this->redirect('/admin/users');
    }

    /**
     * Formulaire de création de compte (admin/superadmin).
     */
    public function createUserForm()
    {
        $this->checkAdminOrSuperAdmin();

        $policyModel = new \App\Models\PasswordPolicy();

        return $this->render('admin/create_user', [
            'title'      => 'Créer un compte',
            'activeMenu' => 'admin',
            'policyJson' => $policyModel->policyJson(),
        ]);
    }

    /**
     * Traite la création de compte (admin/superadmin).
     */
    public function createUser()
    {
        $this->checkAdminOrSuperAdmin();

        $data = $this->getPostData(['username', 'email', 'password_mode', 'password', 'password_confirm', 'global_role', 'reset_duration']);

        $errors = [];

        // Validation username
        if (empty($data['username'])) {
            $errors[] = 'Le nom d\'utilisateur est requis.';
        } elseif (strlen($data['username']) < 3 || strlen($data['username']) > 50) {
            $errors[] = 'Le nom d\'utilisateur doit contenir entre 3 et 50 caractères.';
        } elseif (!preg_match('/^[a-zA-Z0-9_-]+$/', $data['username'])) {
            $errors[] = 'Le nom d\'utilisateur ne peut contenir que des lettres, chiffres, tirets et underscores.';
        }

        // Validation email
        if (empty($data['email'])) {
            $errors[] = 'L\'email est requis.';
        } elseif (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'L\'adresse email n\'est pas valide.';
        }

        // Validation rôle
        $allowedRoles = ['user', 'moderator'];
        $currentRole = current_global_role();
        if ($currentRole === 'superadmin') {
            $allowedRoles[] = 'admin';
        }
        $role = $data['global_role'] ?: 'user';
        if (!in_array($role, $allowedRoles, true)) {
            $errors[] = 'Rôle non autorisé.';
            $role = 'user';
        }

        // Validation mot de passe selon le mode
        $passwordMode = $data['password_mode'] ?? 'manual';
        if ($passwordMode === 'manual') {
            if (empty($data['password'])) {
                $errors[] = 'Le mot de passe est requis.';
            } else {
                $policyModel = new \App\Models\PasswordPolicy();
                $policyErrors = $policyModel->validate($data['password']);
                $errors = array_merge($errors, $policyErrors);
            }
            if ($data['password'] !== $data['password_confirm']) {
                $errors[] = 'Les mots de passe ne correspondent pas.';
            }
        } elseif ($passwordMode === 'email') {
            $resetDuration = (int) ($data['reset_duration'] ?? 1440);
            if ($resetDuration < 5 || $resetDuration > 4320) {
                $errors[] = 'La durée du lien doit être comprise entre 5 minutes et 3 jours.';
            }
        } else {
            $errors[] = 'Mode de mot de passe invalide.';
        }

        // Unicité
        if (empty($errors)) {
            if ($this->userModel->findByUsername($data['username'])) {
                $errors[] = 'Ce nom d\'utilisateur est déjà pris.';
            }
            if ($this->userModel->findByEmail($data['email'])) {
                $errors[] = 'Cette adresse email est déjà utilisée.';
            }
        }

        if (!empty($errors)) {
            $this->setFlash('danger', implode('<br>', $errors));
            $this->redirect('/admin/users/create');
            return;
        }

        // Créer le compte
        $tempPassword = $passwordMode === 'manual' ? $data['password'] : bin2hex(random_bytes(32));
        $userId = $this->userModel->register($data['username'], $data['email'], $tempPassword);

        // Marquer l'email comme vérifié (pas de vérification nécessaire pour un compte créé par un admin)
        $this->userModel->updateRow($userId, [
            'email_verification_required' => 0,
            'email_verified_at' => date('Y-m-d H:i:s'),
        ]);

        // Appliquer le rôle si différent de 'user'
        if ($role !== 'user') {
            $this->userModel->updateGlobalRole($userId, $role);
        }

        // Mode email : envoyer le lien de réinitialisation
        if ($passwordMode === 'email') {
            $resetDuration = (int) ($data['reset_duration'] ?? 1440);
            $resetModel = new \App\Models\PasswordReset();
            $token = $resetModel->createToken($userId, $resetDuration);

            $appUrl = rtrim((string) config('app.url'), '/');
            $resetLink = $appUrl . '/reset-password/' . $token;
            $durationLabel = $this->formatDurationLabel($resetDuration);

            try {
                $mailer = new Mailer();
                $subject = 'Votre compte Scores a été créé';
                $body = $this->buildAccountCreatedEmail($data['username'], $data['email'], $resetLink, $durationLabel);
                $mailer->send($data['email'], $subject, $body);
            } catch (\RuntimeException $e) {
                $this->setFlash('warning', "Compte créé mais l'email n'a pas pu être envoyé.");
                $this->redirect('/admin/users');
                return;
            }
        }

        ActivityLog::logAdmin('user.create', $this->getCurrentUserId(), 'user', $userId, [
            'username'      => $data['username'],
            'email'         => $data['email'],
            'role'          => $role,
            'password_mode' => $passwordMode,
        ]);

        $msg = $passwordMode === 'email'
            ? "Compte de {$data['username']} créé. Un email avec le lien de définition du mot de passe a été envoyé."
            : "Compte de {$data['username']} créé avec le mot de passe défini.";
        $this->setFlash('success', $msg);
        $this->redirect('/admin/users');
    }

    /**
     * Construit l'email HTML de création de compte.
     */
    private function buildAccountCreatedEmail(string $username, string $email, string $resetLink, string $durationLabel): string
    {
        $escapedUsername = htmlspecialchars($username, ENT_QUOTES, 'UTF-8');
        $escapedEmail = htmlspecialchars($email, ENT_QUOTES, 'UTF-8');
        return <<<HTML
<!DOCTYPE html>
<html lang="fr">
<head><meta charset="UTF-8"></head>
<body style="font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, sans-serif; max-width: 600px; margin: 0 auto; padding: 20px; color: #333;">
    <div style="background: linear-gradient(135deg, #4361ee, #3a0ca3); color: white; padding: 30px; border-radius: 12px 12px 0 0; text-align: center;">
        <h1 style="margin: 0; font-size: 24px;">🎲 Scores</h1>
        <p style="margin: 8px 0 0; opacity: 0.9;">Bienvenue !</p>
    </div>
    <div style="background: #ffffff; padding: 30px; border: 1px solid #e0e0e0; border-top: none; border-radius: 0 0 12px 12px;">
        <p>Bonjour <strong>{$escapedUsername}</strong>,</p>
        <p>Un compte a été créé pour vous sur <strong>Scores</strong> avec l'adresse <strong>{$escapedEmail}</strong>.</p>
        <p>Cliquez sur le bouton ci-dessous pour définir votre mot de passe et accéder à votre compte :</p>
        <div style="text-align: center; margin: 30px 0;">
            <a href="{$resetLink}" style="display: inline-block; background: #4361ee; color: white; text-decoration: none; padding: 14px 32px; border-radius: 8px; font-weight: 600; font-size: 16px;">
                Définir mon mot de passe
            </a>
        </div>
        <p style="color: #666; font-size: 14px;">Ce lien est valable <strong>{$durationLabel}</strong> et ne peut être utilisé qu'une seule fois.</p>
        <hr style="border: none; border-top: 1px solid #eee; margin: 20px 0;">
        <p style="color: #999; font-size: 12px;">Si le bouton ne fonctionne pas, copiez-collez ce lien :<br><a href="{$resetLink}" style="color: #4361ee; word-break: break-all;">{$resetLink}</a></p>
    </div>
</body>
</html>
HTML;
    }

    /**
     * Prendre le contrôle d'un compte utilisateur (superadmin uniquement).
     */
    public function impersonate(string $uid)
    {
        $this->requireGlobalRole(['superadmin']);

        $realAdminId = $this->getCurrentUserId();
        $targetUser = $this->userModel->findRow((int) $uid);

        if (!$targetUser) {
            $this->setFlash('danger', 'Utilisateur introuvable.');
            $this->redirect('/admin/users');
            return;
        }

        if ($targetUser['global_role'] === 'superadmin') {
            $this->setFlash('danger', 'Impossible de prendre le contrôle d\'un autre super-administrateur.');
            $this->redirect('/admin/users');
            return;
        }

        // Sauvegarder l'identité réelle du super-admin
        session()->put('impersonator_id', $realAdminId);
        session()->put('impersonator_username', current_username());
        session()->put('impersonator_role', 'superadmin');

        // Basculer sur le compte cible
        Auth::loginUsingId((int) $targetUser['id']);

        ActivityLog::logAdmin('user.impersonate_start', $realAdminId, 'user', (int) $targetUser['id'], [
            'admin_username' => session()->get('impersonator_username'),
            'target_username' => $targetUser['username'],
        ]);

        $this->setFlash('info', 'Vous contrôlez maintenant le compte de ' . $targetUser['username'] . '.');
        $this->redirect('/');
    }

    /**
     * Arrêter la prise de contrôle et revenir au compte super-admin.
     */
    public function stopImpersonate()
    {
        $this->requireAuth();

        $impersonatorId = session()->get('impersonator_id');
        if (!$impersonatorId) {
            $this->redirect('/');
            return;
        }

        $targetUserId = $this->getCurrentUserId();
        $targetUsername = current_username();

        // Restaurer le compte super-admin
        $admin = $this->userModel->findRow((int) $impersonatorId);
        if (!$admin) {
            $this->logoutSession();
            $this->redirect('/login');
            return;
        }

        Auth::loginUsingId((int) $admin['id']);

        // Nettoyer les flags d'impersonation
        session()->put('impersonator_id', null);
        session()->put('impersonator_username', null);
        session()->put('impersonator_role', null);

        ActivityLog::logAdmin('user.impersonate_stop', (int) $admin['id'], 'user', (int) $targetUserId, [
            'admin_username' => $admin['username'],
            'target_username' => $targetUsername,
        ]);

        $this->setFlash('info', 'Vous êtes revenu à votre compte.');
        $this->redirect('/admin/users');
    }
}
