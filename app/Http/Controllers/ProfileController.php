<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\UserGameHistory;
use App\Services\StatsCache;
use App\Services\WinRateCalculator;
use App\Services\Mailer;
use App\Models\User;
use App\Models\PasswordPolicy;
use App\Models\ActivityLog;
use App\Models\RememberToken;
use Illuminate\Support\Facades\DB;

/**
 * Contrôleur de profil utilisateur.
 */
class ProfileController extends Controller
{
    private User $userModel;

    public function __construct()
    {
        $this->userModel = new User();
    }

    /**
     * Affiche le profil de l'utilisateur connecté.
     */
    public function show()
    {
        $this->requireAuth();

        $userId = $this->getCurrentUserId();
        $user   = $this->userModel->findRow($userId);
        if (!$user) {
            $this->setFlash('danger', 'Utilisateur introuvable.');
            $this->redirect('/');
        }

        return $this->render('profile/show', [
            'title'    => 'Mon profil',
            'user'     => $user,
            'winStats' => $this->computeGlobalWinRate($userId),
            'badges'   => $this->badgesFor($userId),
        ]);
    }

    /**
     * Affiche le calendrier de l'utilisateur connecté avec historique filtrable.
     */
    public function calendar()
    {
        $this->requireAuth();

        $userId = $this->getCurrentUserId();
        $historyService = new UserGameHistory();

        $filters = [
            'space_id'     => isset($this->request()->query()['space_id']) && ctype_digit((string) $this->request()->query()['space_id']) ? (int) $this->request()->query()['space_id'] : null,
            'status'       => $this->request()->query()['status'] ?? '',
            'game_type_id' => isset($this->request()->query()['game_type_id']) && ctype_digit((string) $this->request()->query()['game_type_id']) ? (int) $this->request()->query()['game_type_id'] : null,
            'period'       => $this->request()->query()['period'] ?? '30d',
            'from'         => $this->request()->query()['from'] ?? '',
            'to'           => $this->request()->query()['to'] ?? '',
            'month'        => $this->request()->query()['month'] ?? date('Y-m'),
        ];

        $allowedStatuses = ['', 'pending', 'in_progress', 'paused', 'completed'];
        if (!in_array($filters['status'], $allowedStatuses, true)) {
            $filters['status'] = '';
        }

        $allowedPeriods = ['7d', '30d', '90d', '365d', 'custom', 'all'];
        if (!in_array($filters['period'], $allowedPeriods, true)) {
            $filters['period'] = '30d';
        }

        if (!preg_match('/^\d{4}-\d{2}$/', (string) $filters['month'])) {
            $filters['month'] = date('Y-m');
        }

        if (!$this->validateDateYmd($filters['from'])) {
            $filters['from'] = '';
        }
        if (!$this->validateDateYmd($filters['to'])) {
            $filters['to'] = '';
        }

        $spaces = $historyService->spaces($userId);
        $spaceIds = array_map(static fn(array $s): int => (int) $s['id'], $spaces);

        if ($filters['space_id'] !== null && !in_array($filters['space_id'], $spaceIds, true)) {
            $filters['space_id'] = null;
        }

        $gameTypes = $historyService->gameTypes($userId, $filters['space_id']);
        $gameTypeIds = array_map(static fn(array $gt): int => (int) $gt['id'], $gameTypes);
        if ($filters['game_type_id'] !== null && !in_array($filters['game_type_id'], $gameTypeIds, true)) {
            $filters['game_type_id'] = null;
        }

        $page = isset($this->request()->query()['page']) && ctype_digit((string) $this->request()->query()['page']) ? max((int) $this->request()->query()['page'], 1) : 1;
        $perPage = 15;
        $history = $historyService->history($userId, $filters, $page, $perPage);

        return $this->render('profile/calendar', [
            'title'      => 'Mon calendrier',
            'filters'    => $filters,
            'spaces'     => $spaces,
            'gameTypes'  => $gameTypes,
            'history'    => $history,
            'activeMenu' => 'profile-calendar',
        ]);
    }

    /**
     * Point d'entrée JSON pour FullCalendar — renvoie les parties de l'utilisateur
     * dans la plage de dates demandée par le widget.
     */
    public function calendarEvents()
    {
        $this->requireAuth();

        $userId = $this->getCurrentUserId();
        $historyService = new UserGameHistory();

        // FullCalendar envoie start/end en ISO8601 (ex: 2026-03-01T00:00:00)
        $rawStart = $this->request()->query()['start'] ?? '';
        $rawEnd   = $this->request()->query()['end']   ?? '';

        $dateStart = preg_match('/^\d{4}-\d{2}-\d{2}/', $rawStart)
            ? substr($rawStart, 0, 10) . ' 00:00:00' : null;
        $dateEnd   = preg_match('/^\d{4}-\d{2}-\d{2}/', $rawEnd)
            ? substr($rawEnd, 0, 10) . ' 23:59:59' : null;

        // Filtres optionnels transmis depuis le formulaire de la page
        $spaceId = isset($this->request()->query()['space_id']) && ctype_digit((string) $this->request()->query()['space_id']) && (int) $this->request()->query()['space_id'] > 0
            ? (int) $this->request()->query()['space_id'] : null;
        $status  = in_array($this->request()->query()['status'] ?? '', ['', 'pending', 'in_progress', 'paused', 'completed'], true)
            ? ($this->request()->query()['status'] ?? '') : '';
        $gameTypeId = isset($this->request()->query()['game_type_id']) && ctype_digit((string) $this->request()->query()['game_type_id']) && (int) $this->request()->query()['game_type_id'] > 0
            ? (int) $this->request()->query()['game_type_id'] : null;

        // Vérification que l'espace demandé appartient bien à l'utilisateur
        if ($spaceId !== null) {
            $userSpaceIds = array_map('intval', array_column($historyService->spaces($userId), 'id'));
            if (!in_array($spaceId, $userSpaceIds, true)) {
                $spaceId = null;
            }
        }

        $rows = $historyService->calendarGames($userId, $spaceId, $status, $gameTypeId, $dateStart, $dateEnd);

        $statusLabels = [
            'completed'   => 'Terminée',
            'in_progress' => 'En cours',
            'paused'      => 'En pause',
            'pending'     => 'En attente',
        ];

        $events = [];
        foreach ($rows as $g) {
            $startDt  = $g['started_at'] ?: $g['created_at'];
            $endDt    = $g['ended_at']   ?: null;
            $isWinner = (int) ($g['my_is_winner'] ?? 0) === 1;

            $title = $g['game_type_name'];
            if ($g['status'] === 'completed') {
                $title .= $isWinner ? ' 🏆' : ' ✗';
            } elseif ($g['status'] !== 'pending') {
                $title .= ' ⏳';
            }

            $cssClass = match ($g['status']) {
                'completed'   => $isWinner ? 'fc-ev-win' : 'fc-ev-loss',
                'in_progress' => 'fc-ev-ongoing',
                'paused'      => 'fc-ev-paused',
                default       => 'fc-ev-pending',
            };

            $events[] = [
                'id'         => (string) $g['id'],
                'title'      => $title,
                'start'      => $startDt,
                'end'        => $endDt,
                'url'        => '/spaces/' . $g['space_id'] . '/games/' . $g['id'],
                'classNames' => [$cssClass],
                'extendedProps' => [
                    'entry_type'   => 'game',
                    'space'        => $g['space_name'],
                    'game_type'    => $g['game_type_name'],
                    'status'       => $statusLabels[$g['status']] ?? $g['status'],
                    'is_winner'    => $isWinner,
                    'player_count' => (int) $g['player_count'],
                    'rank'         => $g['my_rank'],
                ],
            ];
        }

        $competitionRows = $historyService->calendarCompetitions($userId, $spaceId, $dateStart, $dateEnd);

        $competitionStatusLabels = [
            'planned' => 'Planifiée',
            'active'  => 'Active',
            'paused'  => 'En pause',
            'closed'  => 'Clôturée',
        ];

        foreach ($competitionRows as $c) {
            $asPlayer = (int) ($c['as_player'] ?? 0) === 1;
            $asReferee = (int) ($c['as_referee'] ?? 0) === 1;

            $roles = [];
            if ($asPlayer) {
                $roles[] = 'joueur';
            }
            if ($asReferee) {
                $roles[] = 'arbitre';
            }
            if (empty($roles)) {
                continue;
            }

            $roleLabel = implode(' + ', $roles);
            $cssClass = ($asPlayer && $asReferee)
                ? 'fc-ev-comp-both'
                : ($asReferee ? 'fc-ev-comp-referee' : 'fc-ev-comp-player');

            $events[] = [
                'id'    => 'competition-' . (int) $c['id'] . '-' . str_replace(' ', '-', $roleLabel),
                'title' => 'Compétition : ' . $c['name'] . ' (' . $roleLabel . ')',
                'start' => $c['starts_at'],
                'end'   => $c['ends_at'],
                'url'   => '/spaces/' . $c['space_id'] . '/competitions/' . $c['id'],
                'classNames' => [$cssClass],
                'extendedProps' => [
                    'entry_type' => 'competition',
                    'space'      => $c['space_name'],
                    'status'     => $competitionStatusLabels[$c['status']] ?? $c['status'],
                    'role'       => $roleLabel,
                ],
            ];
        }

        $this->json($events);
    }

    /**
     * Formulaire de modification du profil.
     */
    public function editForm()
    {
        $this->requireAuth();

        $user = $this->userModel->findRow($this->getCurrentUserId());
        $policyModel = new PasswordPolicy();

        return $this->render('profile/edit', [
            'title'         => 'Modifier mon profil',
            'user'          => $user,
            'policySummary' => $policyModel->getSummary(),
            'policyJson'    => $policyModel->policyJson(),
        ]);
    }

    /**
     * Traite la modification du profil.
     */
    public function update()
    {
        $this->requireAuth();

        $userId = $this->getCurrentUserId();
        $data = $this->getPostData(['username', 'email', 'bio', 'current_password', 'new_password', 'new_password_confirm']);
        // Checkbox : présente = 1, absente = 0
        $data['show_win_rate_public'] = isset($this->request()->post()['show_win_rate_public']) ? 1 : 0;

        $errors = [];
        $removeAvatar = isset($this->request()->post()['remove_avatar']) && $this->request()->post()['remove_avatar'] === '1';

        // Validation username
        if (empty($data['username'])) {
            $errors[] = 'Le nom d\'utilisateur est requis.';
        } elseif (strlen($data['username']) < 3 || strlen($data['username']) > 50) {
            $errors[] = 'Le nom d\'utilisateur doit contenir entre 3 et 50 caractères.';
        } else {
            $existing = $this->userModel->findByUsername($data['username']);
            if ($existing && $existing['id'] !== $userId) {
                $errors[] = 'Ce nom d\'utilisateur est déjà pris.';
            }
        }

        // Validation email
        if (empty($data['email'])) {
            $errors[] = 'L\'email est requis.';
        } elseif (!filter_var($data['email'], FILTER_VALIDATE_EMAIL)) {
            $errors[] = 'L\'adresse email n\'est pas valide.';
        } else {
            $existing = $this->userModel->findByEmail($data['email']);
            if ($existing && $existing['id'] !== $userId) {
                $errors[] = 'Cette adresse email est déjà utilisée.';
            }
        }

        // Gestion de l'avatar
        $avatarPath = null;
        if ($removeAvatar || (isset($this->uploadedFiles()['avatar']) && $this->uploadedFiles()['avatar']['error'] === UPLOAD_ERR_OK)) {
            $this->checkUserRestriction('profile_photo_manage', null, '/profile/edit');
        }

        if ($removeAvatar) {
            $avatarPath = '__REMOVE__';
        } elseif (isset($this->uploadedFiles()['avatar']) && $this->uploadedFiles()['avatar']['error'] === UPLOAD_ERR_OK
            && !feature_enabled('avatar_upload')) {
            $errors[] = \App\Support\Features::disabledMessage('avatar_upload');
        } elseif (isset($this->uploadedFiles()['avatar']) && $this->uploadedFiles()['avatar']['error'] === UPLOAD_ERR_OK) {
            $stored = (new \App\Services\AvatarStorage())->store($this->request()->file('avatar'), $userId);
            if ($stored['error'] !== null) {
                $errors[] = $stored['error'];
            } else {
                $avatarPath = $stored['path'];
            }
        } elseif (isset($this->uploadedFiles()['avatar']) && $this->uploadedFiles()['avatar']['error'] !== UPLOAD_ERR_NO_FILE) {
            // Erreur d'upload
            $uploadErrors = [
                UPLOAD_ERR_INI_SIZE   => 'Le fichier dépasse la taille maximale autorisée par le serveur.',
                UPLOAD_ERR_FORM_SIZE  => 'Le fichier dépasse la taille maximale du formulaire.',
                UPLOAD_ERR_PARTIAL    => 'Le fichier n\'a été que partiellement téléchargé.',
                UPLOAD_ERR_NO_TMP_DIR => 'Dossier temporaire manquant.',
                UPLOAD_ERR_CANT_WRITE => 'Impossible d\'enregistrer le fichier sur le disque.',
                UPLOAD_ERR_EXTENSION  => 'Une extension PHP a bloqué l\'upload.',
            ];
            $errors[] = $uploadErrors[$this->uploadedFiles()['avatar']['error']] ?? 'Erreur inconnue lors de l\'upload.';
        }

        // Changement de mot de passe
        if (!empty($data['new_password'])) {
            if (empty($data['current_password'])) {
                $errors[] = 'Le mot de passe actuel est requis pour changer de mot de passe.';
            } else {
                $user = $this->userModel->findRow($userId);
                if (!password_verify($data['current_password'], $user['password_hash'])) {
                    $errors[] = 'Le mot de passe actuel est incorrect.';
                }
            }

            // Valider contre la politique de mot de passe
            $policyModel = new PasswordPolicy();
            $policyErrors = $policyModel->validate($data['new_password']);
            $errors = array_merge($errors, $policyErrors);

            if ($data['new_password'] !== $data['new_password_confirm']) {
                $errors[] = 'Les nouveaux mots de passe ne correspondent pas.';
            }
        }

        if (!empty($errors)) {
            $this->setFlash('danger', implode('<br>', $errors));
            $this->redirect('/profile/edit');
        }

        // Mise à jour du profil
        $updateData = [
            'username'             => $data['username'],
            'email'                => $data['email'],
            'bio'                  => $data['bio'],
            'show_win_rate_public' => $data['show_win_rate_public'],
        ];

        if ($avatarPath === '__REMOVE__') {
            $updateData['avatar'] = null;
        } elseif ($avatarPath) {
            $updateData['avatar'] = $avatarPath;
        }
        if (array_key_exists('avatar', $updateData)) {
            (new \App\Services\AvatarStorage())->delete($this->userModel->findRow($userId)['avatar'] ?? null);
        }

        $this->userModel->updateProfile($userId, $updateData);

        ActivityLog::logAuth('profile.update', $userId);

        // Mise à jour du mot de passe si demandé
        if (!empty($data['new_password'])) {
            $this->userModel->updatePassword($userId, $data['new_password']);
            ActivityLog::logAuth('password.change', $userId);
        }

        $this->setFlash('success', 'Profil mis à jour avec succès.');
        $this->redirect('/profile');
    }

    /**
     * Démarre une demande de suppression de compte (grâce de 15 jours).
     */
    public function requestDeletion()
    {
        $this->requireAuth();

        $userId = $this->getCurrentUserId();
        $currentPassword = trim((string) ($this->request()->post()['current_password_delete'] ?? ''));
        $confirm = (string) ($this->request()->post()['confirm_delete_account'] ?? '0');

        if ($confirm !== '1') {
            $this->setFlash('danger', 'Vous devez confirmer la demande de suppression de compte.');
            $this->redirect('/profile/edit');
        }

        if ($currentPassword === '') {
            $this->setFlash('danger', 'Le mot de passe actuel est requis pour supprimer le compte.');
            $this->redirect('/profile/edit');
        }

        $user = $this->userModel->findRow((int) $userId);
        if (!$user) {
            $this->setFlash('danger', 'Utilisateur introuvable.');
            $this->redirect('/profile/edit');
        }

        $status = (string) ($user['account_status'] ?? User::ACCOUNT_STATUS_ACTIVE);
        if ($status !== User::ACCOUNT_STATUS_ACTIVE) {
            $this->setFlash('warning', 'Une demande de suppression est déjà en cours ou le compte est suspendu.');
            $this->redirect('/login');
        }

        if (!password_verify($currentPassword, (string) $user['password_hash'])) {
            $this->setFlash('danger', 'Mot de passe actuel incorrect.');
            $this->redirect('/profile/edit');
        }

        $effectiveAt = $this->userModel->requestDeletion((int) $userId);
        if ($effectiveAt === null) {
            $this->setFlash('danger', 'Impossible de planifier la suppression du compte.');
            $this->redirect('/profile/edit');
        }

        ActivityLog::logAuth('account.deletion.requested', (int) $userId, [
            'effective_at' => $effectiveAt,
        ]);

        // Révoquer toutes les sessions persistantes immédiatement.
        (new RememberToken())->deleteByUser((int) $userId);

        try {
            $mailer = new Mailer();
            $mailer->send(
                (string) $user['email'],
                'Scores — Demande de suppression de compte enregistrée',
                $this->buildAccountDeletionRequestedEmail((string) $user['username'], (string) $effectiveAt)
            );
        } catch (\RuntimeException $e) {
            if (config('app.debug')) {
                error_log('Account deletion request mail error: ' . $e->getMessage());
            }
        }

        $this->logoutSession();
        $this->setFlash(
            'info',
            'Votre demande de suppression a été enregistrée. Le compte est désactivé pendant 15 jours. '
            . 'Vous recevrez un email de confirmation une fois l\'anonymisation effective.'
        );
        $this->redirect('/login');
    }

    /**
     * Taux de victoire global d'un utilisateur, avec le détail par espace.
     */
    private function computeGlobalWinRate(int $userId): ?array
    {
        return StatsCache::remember('win-rate:' . $userId, fn () => (new WinRateCalculator())->forUser($userId));
    }

    /** @return list<array<string, mixed>> */
    private function badgesFor(int $userId): array
    {
        return StatsCache::remember('badges:' . $userId, fn () => (new \App\Services\Badges())->forUser($userId))['badges'];
    }

    /**
     * Validation simple du format date (YYYY-MM-DD).
     */
    private function validateDateYmd(string $value): bool
    {
        if ($value === '' || !preg_match('/^\d{4}-\d{2}-\d{2}$/', $value)) {
            return false;
        }
        $dt = \DateTime::createFromFormat('Y-m-d', $value);
        return $dt !== false && $dt->format('Y-m-d') === $value;
    }

    /**
     * Affiche le profil public d'un utilisateur (accessible à tous).
     */
    public function showPublic(string $username)
    {
        $user = $this->userModel->findByUsername($username);
        $isHidden = !$user
            || ((string) ($user['account_status'] ?? User::ACCOUNT_STATUS_ACTIVE) !== User::ACCOUNT_STATUS_ACTIVE)
            || !empty($user['is_anonymized']);

        if ($isHidden) {
            $this->setFlash('danger', 'Utilisateur introuvable.');
            $this->redirect('/leaderboard');
        }

        return $this->render('profile/show_public', [
            'title'    => 'Profil de ' . $user['username'],
            'user'     => $user,
            'winStats' => $this->computeGlobalWinRate((int) $user['id']),
            'badges'   => $this->badgesFor((int) $user['id']),
        ]);
    }

    /**
     * Email envoyé lors de la demande de suppression de compte.
     */
    private function buildAccountDeletionRequestedEmail(string $username, string $effectiveAt): string
    {
        $effectiveDate = date('d/m/Y à H:i', strtotime($effectiveAt));
        $appName = 'Scores';

        return '<p>Bonjour ' . e($username) . ',</p>'
            . '<p>Votre demande de suppression de compte a bien été enregistrée.</p>'
            . '<p>Votre compte est désormais désactivé pendant 15 jours. '
            . 'La suppression effective (anonymisation) est prévue le <strong>' . e($effectiveDate) . '</strong>.</p>'
            . '<p>Conformément au droit à l\'oubli, vos données personnelles seront anonymisées '
            . 'tout en conservant les données de jeu nécessaires aux statistiques agrégées.</p>'
            . '<p>L\'équipe ' . e($appName) . '</p>';
    }
}
