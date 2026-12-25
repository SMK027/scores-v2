<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Models\Space;
use App\Models\Player;
use App\Models\Game;
use App\Models\ActivityLog;
use App\Models\SpaceMember;
use App\Services\Mailer;

/**
 * Administration — Supervision des espaces : restrictions, suppression programmée, joueurs supprimés.
 */
class SpaceController extends AdminController
{
    /**
     * Liste des espaces.
     */
    public function spaces()
    {
        $this->checkAdmin();

        $search = trim($this->request()->query()['search'] ?? '');
        $status = $this->request()->query()['status'] ?? '';
        $sort   = $this->request()->query()['sort'] ?? '';

        $query = Space::query()
            ->from('spaces as s')
            ->join('users as u', 'u.id', '=', 's.created_by')
            ->select('s.*', 'u.username as owner_name')
            ->selectSub(SpaceMember::query()->selectRaw('COUNT(*)')->whereColumn('space_members.space_id', 's.id'), 'member_count')
            ->selectSub(Game::query()->selectRaw('COUNT(*)')->whereColumn('games.space_id', 's.id'), 'game_count');

        if ($search !== '') {
            $like = '%' . $search . '%';
            $query->where(fn ($q) => $q->where('s.name', 'like', $like)->orWhere('u.username', 'like', $like));
        }

        match ($status) {
            'restricted' => $query->whereNotNull('s.restrictions'),
            'deletion'   => $query->whereNotNull('s.scheduled_deletion_at'),
            'clean'      => $query->whereNull('s.restrictions')->whereNull('s.scheduled_deletion_at'),
            default      => null,
        };

        match ($sort) {
            'name'         => $query->orderBy('s.name'),
            'members_desc' => $query->orderByDesc('member_count'),
            'members_asc'  => $query->orderBy('member_count'),
            'games_desc'   => $query->orderByDesc('game_count'),
            'games_asc'    => $query->orderBy('game_count'),
            'oldest'       => $query->orderBy('s.created_at'),
            default        => $query->orderByRaw('s.scheduled_deletion_at IS NOT NULL DESC, s.restrictions IS NOT NULL DESC, s.created_at DESC'),
        };

        $spaces = Space::rows($query);

        return $this->render('admin/spaces', [
            'title'      => 'Gestion des espaces',
            'activeMenu' => 'admin',
            'spaces'     => $spaces,
            'search'     => $search,
            'status'     => $status,
            'sort'       => $sort,
        ]);
    }

    /**
     * Liste des joueurs supprimés (soft delete) avec restauration possible.
     */
    public function deletedPlayers()
    {
        $this->checkAdmin();

        $page = max(1, (int) ($this->request()->query()['page'] ?? 1));
        $perPage = 25;

        $search = trim((string) ($this->request()->query()['q'] ?? ''));

        $query = Player::query()
            ->from('players as p')
            ->join('spaces as s', 's.id', '=', 'p.space_id')
            ->leftJoin('users as u', 'u.id', '=', 'p.user_id')
            ->whereNotNull('p.deleted_at')
            ->select('p.id', 'p.name', 'p.space_id', 'p.user_id', 'p.deleted_at', 's.name as space_name', 'u.username as linked_username')
            ->orderByDesc('p.deleted_at');

        if ($search !== '') {
            $like = '%' . $search . '%';
            $query->where(fn ($q) => $q->where('p.name', 'like', $like)->orWhere('s.name', 'like', $like)->orWhere('u.username', 'like', $like));
        }

        $result = Player::paginateRows($query, $page, $perPage, null, 1);
        $players = $result['data'];
        $total = $result['total'];
        $lastPage = $result['lastPage'];

        return $this->render('admin/deleted_players', [
            'title'      => 'Joueurs supprimés',
            'activeMenu' => 'admin',
            'players'    => $players,
            'search'     => $search,
            'pagination' => [
                'page' => $page,
                'lastPage' => $lastPage,
                'total' => $total,
                'perPage' => $perPage,
            ],
        ]);
    }

    /**
     * Restaure un joueur supprimé (soft delete).
     */
    public function restoreDeletedPlayer(string $pid)
    {
        $this->checkAdmin();

        $player = $this->playerModel->findDeletedById((int) $pid);
        if (!$player) {
            $this->setFlash('danger', 'Joueur supprimé introuvable.');
            $this->redirect('/admin/players/deleted');
            return;
        }

        $requestedBy = trim((string) ($this->request()->post()['requested_by'] ?? ''));
        $requestNote = trim((string) ($this->request()->post()['request_note'] ?? ''));

        $linkedUserId = (int) ($player['user_id'] ?? 0);
        if ($linkedUserId > 0 && $this->playerModel->isUserLinkedInSpace((int) $player['space_id'], $linkedUserId)) {
            $this->setFlash('danger', 'Restauration impossible: ce compte utilisateur est déjà lié à un autre joueur actif dans cet espace.');
            $this->redirect('/admin/players/deleted');
            return;
        }

        $restored = $this->playerModel->restore((int) $pid);
        if (!$restored) {
            $this->setFlash('warning', 'Aucune restauration effectuée.');
            $this->redirect('/admin/players/deleted');
            return;
        }

        ActivityLog::logAdmin(
            'player.restore',
            $this->getCurrentUserId(),
            'player',
            (int) $pid,
            [
                'player_name' => (string) $player['name'],
                'space_id' => (int) $player['space_id'],
                'requested_by' => $requestedBy !== '' ? $requestedBy : null,
                'request_note' => $requestNote !== '' ? $requestNote : null,
            ]
        );

        $this->setFlash('success', 'Le joueur a été restauré.');
        $this->redirect('/admin/players/deleted');
    }

    /**
     * Formulaire de gestion des restrictions d'un espace.
     */
    public function spaceRestrictions(string $id)
    {
        $this->checkAdminOrSuperAdmin();

        $spaceModel = new Space();
        $space = $spaceModel->findRow((int) $id);
        if (!$space) {
            $this->setFlash('danger', 'Espace introuvable.');
            $this->redirect('/admin/spaces');
            return;
        }

        $restrictions = $spaceModel->getRestrictions((int) $id);

        return $this->render('admin/space_restrictions', [
            'title'           => 'Restrictions — ' . $space['name'],
            'activeMenu'      => 'admin',
            'space'           => $space,
            'restrictions'    => $restrictions,
            'restrictionKeys' => Space::RESTRICTION_KEYS,
        ]);
    }

    /**
     * Enregistre les restrictions d'un espace.
     */
    public function updateSpaceRestrictions(string $id)
    {
        $this->checkAdminOrSuperAdmin();

        $spaceModel = new Space();
        $space = $spaceModel->findRow((int) $id);
        if (!$space) {
            $this->setFlash('danger', 'Espace introuvable.');
            $this->redirect('/admin/spaces');
            return;
        }

        $restrictions = [];
        foreach (array_keys(Space::RESTRICTION_KEYS) as $key) {
            if (!empty($this->request()->post()['restrict_' . $key])) {
                $restrictions[$key] = true;
            }
        }

        $reason = trim($this->request()->post()['reason'] ?? '');

        if (!empty($restrictions) && empty($reason)) {
            $this->setFlash('danger', 'Un motif est requis pour appliquer des restrictions.');
            $this->redirect('/admin/spaces/' . $id . '/restrictions');
            return;
        }

        $spaceModel->setRestrictions((int) $id, $restrictions, $reason, $this->getCurrentUserId());

        ActivityLog::logAdmin(
            empty($restrictions) ? 'space.restrictions_removed' : 'space.restrictions_updated',
            $this->getCurrentUserId(),
            'space',
            (int) $id,
            ['restrictions' => $restrictions, 'reason' => $reason]
        );

        // Notifier les gestionnaires par email (BCC)
        if (!empty($restrictions)) {
            $restrictionLabels = [];
            foreach ($restrictions as $key => $v) {
                if (!empty(Space::RESTRICTION_KEYS[$key])) {
                    $restrictionLabels[] = Space::RESTRICTION_KEYS[$key];
                }
            }
            $html = '<h2>⚠️ Restrictions appliquées à votre espace « ' . htmlspecialchars($space['name']) . ' »</h2>'
                  . '<p>L\'administration a appliqué des restrictions sur votre espace :</p>'
                  . '<ul><li>' . implode('</li><li>', array_map('htmlspecialchars', $restrictionLabels)) . '</li></ul>'
                  . '<p><strong>Motif :</strong> ' . htmlspecialchars($reason) . '</p>'
                  . '<p>Veuillez corriger les infractions aux CGU pour que ces restrictions soient levées.</p>';
            $this->notifySpaceManagers((int) $id, 'Restrictions appliquées — ' . $space['name'], $html);
        }

        $this->setFlash('success', empty($restrictions)
            ? 'Toutes les restrictions ont été levées.'
            : 'Restrictions mises à jour.'
        );
        $this->redirect('/admin/spaces/' . $id . '/restrictions');
    }

    // ─── Auto-destruction programmée ──────────────────────────

    /**
     * Page de planification de la suppression d'un espace.
     */
    public function scheduleDeletion(string $id)
    {
        $this->checkAdminOrSuperAdmin();

        $space = $this->spaceModel->findRow((int) $id);
        if (!$space) {
            $this->setFlash('danger', 'Espace introuvable.');
            $this->redirect('/admin/spaces');
            return;
        }

        return $this->render('admin/schedule_deletion', [
            'title'      => 'Suppression programmée — ' . $space['name'],
            'activeMenu' => 'admin',
            'space'      => $space,
        ]);
    }

    /**
     * Enregistre la planification de suppression.
     */
    public function updateScheduleDeletion(string $id)
    {
        $this->checkAdminOrSuperAdmin();

        $space = $this->spaceModel->findRow((int) $id);
        if (!$space) {
            $this->setFlash('danger', 'Espace introuvable.');
            $this->redirect('/admin/spaces');
            return;
        }

        $datetimeInput = trim($this->request()->post()['scheduled_at'] ?? '');
        $reason = trim($this->request()->post()['deletion_reason'] ?? '');

        if (empty($datetimeInput) || empty($reason)) {
            $this->setFlash('danger', 'La date/heure et le motif sont obligatoires.');
            $this->redirect('/admin/spaces/' . $id . '/schedule-deletion');
            return;
        }

        // Valider et convertir en datetime Paris
        try {
            $paris = new \DateTimeZone('Europe/Paris');
            $dt = new \DateTimeImmutable($datetimeInput, $paris);
            $now = new \DateTimeImmutable('now', $paris);

            if ($dt <= $now) {
                $this->setFlash('danger', 'La date de suppression doit être dans le futur.');
                $this->redirect('/admin/spaces/' . $id . '/schedule-deletion');
                return;
            }

            $minDt = $now->modify('+45 minutes');
            if ($dt < $minDt) {
                $this->setFlash('danger', 'La date de suppression doit être au moins 45 minutes après l\'heure actuelle.');
                $this->redirect('/admin/spaces/' . $id . '/schedule-deletion');
                return;
            }

            $datetimeParis = $dt->format('Y-m-d H:i:s');
        } catch (\Exception $e) {
            if ($e instanceof \Illuminate\Http\Exceptions\HttpResponseException) {
                throw $e; // redirection émise ci-dessus
            }
            $this->setFlash('danger', 'Format de date invalide.');
            $this->redirect('/admin/spaces/' . $id . '/schedule-deletion');
            return;
        }

        $this->spaceModel->scheduleDeletion((int) $id, $datetimeParis, $reason, $this->getCurrentUserId());

        ActivityLog::logAdmin(
            'space.deletion_scheduled',
            $this->getCurrentUserId(),
            'space',
            (int) $id,
            ['scheduled_at' => $datetimeParis, 'reason' => $reason]
        );

        // Notifier les gestionnaires par email (BCC)
        $html = '<h2>💣 Suppression programmée de votre espace « ' . htmlspecialchars($space['name']) . ' »</h2>'
              . '<p>L\'administration a programmé la suppression automatique de votre espace.</p>'
              . '<p><strong>Date de suppression :</strong> ' . $dt->format('d/m/Y à H:i') . ' (heure de Paris)</p>'
              . '<p><strong>Motif :</strong> ' . htmlspecialchars($reason) . '</p>'
              . '<p>Si vous ne corrigez pas les infractions aux CGU avant cette date, l\'espace sera <strong>définitivement supprimé</strong>.</p>';
        $this->notifySpaceManagers((int) $id, 'Suppression programmée — ' . $space['name'], $html);

        $this->setFlash('success', 'Suppression programmée le ' . $dt->format('d/m/Y à H:i') . ' (heure de Paris).');
        $this->redirect('/admin/spaces/' . $id . '/schedule-deletion');
    }

    /**
     * Annule la suppression programmée d'un espace.
     */
    public function cancelScheduledDeletion(string $id)
    {
        $this->checkAdminOrSuperAdmin();

        $space = $this->spaceModel->findRow((int) $id);
        if (!$space) {
            $this->setFlash('danger', 'Espace introuvable.');
            $this->redirect('/admin/spaces');
            return;
        }

        $this->spaceModel->cancelDeletion((int) $id);

        ActivityLog::logAdmin(
            'space.deletion_cancelled',
            $this->getCurrentUserId(),
            'space',
            (int) $id
        );

        $this->setFlash('success', 'La suppression programmée a été annulée.');
        $this->redirect('/admin/spaces/' . $id . '/schedule-deletion');
    }

    /**
     * Récupère les emails des gestionnaires (admin, manager) et du créateur d'un espace,
     * puis envoie un email unique en BCC.
     */
    private function notifySpaceManagers(int $spaceId, string $subject, string $htmlBody): void
    {
        try {
            $spaceMemberModel = new SpaceMember();
            $members = $spaceMemberModel->findBySpace($spaceId);
            $space = $this->spaceModel->findRow($spaceId);

            $emails = [];
            foreach ($members as $member) {
                if (in_array($member['role'], ['admin', 'manager'], true) && !empty($member['email'])) {
                    $emails[] = $member['email'];
                }
            }

            // Ajouter le créateur s'il n'est pas déjà dans la liste
            if ($space && !empty($space['created_by'])) {
                $creator = $this->userModel->findRow((int) $space['created_by']);
                if ($creator && !empty($creator['email'])) {
                    $emails[] = $creator['email'];
                }
            }

            $emails = array_unique(array_filter($emails));
            if (!empty($emails)) {
                (new Mailer())->sendBcc($emails, $subject, $htmlBody);
            }
        } catch (\Exception $e) {
            error_log('Notification espace #' . $spaceId . ' : ' . $e->getMessage());
        }
    }
}
