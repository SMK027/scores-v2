<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\SpaceAccess;
use App\Models\Round;
use App\Models\Game;
use App\Models\Space;
use App\Models\ActivityLog;
use App\Services\RoundService;

class RoundController extends Controller
{
    private Round $round;
    private Game $game;
    private Space $spaceModel;
    private RoundService $rounds;

    public function __construct()
    {
        $this->round      = new Round();
        $this->game       = new Game();
        $this->spaceModel = new Space();
        $this->rounds     = new RoundService();
    }

    /**
     * Vérifie l'accès à l'espace et retourne les infos.
     */
    private function checkAccess(string $id, array $roles = ['admin', 'manager', 'member']): array
    {
        $this->requireAuth();
        $space = $this->spaceModel->findRow((int) $id);
        if (!$space) {
            if ($this->isAjax()) {
                $this->jsonResponse(['success' => false, 'message' => 'Espace introuvable.']);
            }
            $this->setFlash('danger', 'Espace introuvable.');
            $this->redirect('/spaces');
        }
        $member = SpaceAccess::checkSpaceAccess((int) $id, $this->getCurrentUserId(), $roles);
        if (!$member) {
            if ($this->isAjax()) {
                $this->jsonResponse(['success' => false, 'message' => 'Accès non autorisé.']);
            }
            $this->setFlash('danger', 'Accès non autorisé.');
            $this->redirect('/spaces');
        }
        return ['space' => $space, 'member' => $member];
    }

    /**
     * Vérifie si la partie de compétition est protégée pour l'utilisateur courant.
     */
    private function isCompetitionProtected(array $game): bool
    {
        return !empty($game['competition_id']) && !SpaceAccess::isGlobalStaff();
    }

    /**
     * Partie de l'espace et manche de la partie, sinon redirection.
     *
     * @return array{0: array, 1: ?array}
     */
    private function loadGameAndRound(string $id, string $gid, ?string $rid = null, bool $withDetails = false, string $protectedVerb = 'modifiées'): array
    {
        $game = $withDetails ? $this->game->findWithDetails((int) $gid) : $this->game->findRow((int) $gid);
        if (!$game || (int) $game['space_id'] !== (int) $id) {
            $this->fail('danger', 'Partie introuvable.', "/spaces/{$id}/games");
        }

        if ($this->isCompetitionProtected($game)) {
            $this->fail('danger', "Les parties de compétition ne peuvent être {$protectedVerb} que par l'équipe de modération globale.", "/spaces/{$id}/games/{$gid}");
        }

        $round = null;
        if ($rid !== null) {
            $round = $this->round->findRow((int) $rid);
            if (!$round || (int) $round['game_id'] !== (int) $gid) {
                $this->fail('danger', 'Manche introuvable.', "/spaces/{$id}/games/{$gid}");
            }
        }

        return [$game, $round];
    }

    /**
     * Message d'erreur (JSON pour les appels AJAX, sinon flash + redirection).
     */
    private function fail(string $type, string $message, string $redirectUrl): never
    {
        if ($this->isAjax()) {
            $this->jsonResponse(['success' => false, 'message' => $message]);
        }
        $this->setFlash($type, $message);
        $this->redirect($redirectUrl);
    }

    /**
     * Créer une nouvelle manche.
     */
    public function create(string $id, string $gid)
    {
        $this->checkAccess($id);
        [$game] = $this->loadGameAndRound($id, $gid);

        try {
            $this->rounds->create($game, $this->getPostData(['notes'])['notes'] ?: null);
        } catch (\DomainException $e) {
            $this->fail('warning', $e->getMessage(), "/spaces/{$id}/games/{$gid}");
        }

        ActivityLog::logSpace((int) $id, 'round.create', $this->getCurrentUserId(), 'game', (int) $gid);

        $this->setFlash('success', 'Manche ajoutée avec succès.');
        $this->redirect("/spaces/{$id}/games/{$gid}");
    }

    /**
     * Crée une manche déjà terminée dont la durée correspond à la moyenne
     * du type de jeu de la partie. Réservé aux administrateurs et gestionnaires.
     */
    public function createWithAvgDuration(string $id, string $gid)
    {
        $this->checkAccess($id, ['admin', 'manager']);
        [$game] = $this->loadGameAndRound($id, $gid);

        try {
            $created = $this->rounds->createWithAverageDuration($game, $this->getPostData(['notes'])['notes'] ?: null);
        } catch (\DomainException $e) {
            $this->fail('warning', $e->getMessage(), "/spaces/{$id}/games/{$gid}");
        }

        ActivityLog::logSpace((int) $id, 'round.create_avg_duration', $this->getCurrentUserId(), 'round', $created['id'], [
            'game_id'          => (int) $gid,
            'duration_seconds' => $created['duration'],
        ]);

        $this->setFlash('success', sprintf('Manche créée avec la durée moyenne (%s).', format_duration($created['duration'])));
        $this->redirect("/spaces/{$id}/games/{$gid}");
    }

    /**
     * Enregistrer/mettre à jour les scores d'une manche.
     */
    public function updateScores(string $id, string $gid, string $rid)
    {
        $ctx = $this->checkAccess($id);
        [$game, $round] = $this->loadGameAndRound($id, $gid, $rid, withDetails: true);

        // Seuls admin/manager peuvent modifier une manche terminée
        if ($round['status'] === 'completed' && !in_array($ctx['member']['role'], ['admin', 'manager'], true)) {
            $this->fail('warning', 'Cette manche est déjà terminée.', "/spaces/{$id}/games/{$gid}");
        }

        try {
            $wasCompleted = $this->rounds->saveScores($game, $round, (array) ($this->request()->post()['scores'] ?? []));
        } catch (\Exception $e) {
            report($e);
            $message = $e instanceof \DomainException
                ? 'Erreur lors de l\'enregistrement : ' . $e->getMessage()
                : 'Erreur lors de l\'enregistrement des scores.';
            $this->fail('danger', $message, "/spaces/{$id}/games/{$gid}");
        }

        $msg = $wasCompleted ? 'Scores corrigés.' : 'Scores enregistrés, manche terminée.';
        ActivityLog::logSpace((int) $id, $wasCompleted ? 'round.scores_corrected' : 'round.scores_saved', $this->getCurrentUserId(), 'round', (int) $rid, ['game_id' => (int) $gid]);

        // « Enregistrer et manche suivante » : enchaîne la création de la manche suivante.
        $nextRoundId = null;
        if (!$wasCompleted && !empty($this->request()->post()['next_round'])) {
            try {
                $nextRoundId = $this->rounds->create($game);
                ActivityLog::logSpace((int) $id, 'round.create', $this->getCurrentUserId(), 'game', (int) $gid);
                $msg .= ' Manche suivante démarrée.';
            } catch (\DomainException $e) {
                $msg .= ' ' . $e->getMessage();
            }
        }

        if ($this->isAjax()) {
            $this->jsonResponse(['success' => true, 'message' => $msg, 'next_round_id' => $nextRoundId]);
        }

        $this->setFlash('success', $msg);
        $this->redirect("/spaces/{$id}/games/{$gid}" . ($nextRoundId ? "#round-{$nextRoundId}" : ''));
    }

    /**
     * Changer le statut d'une manche.
     */
    public function updateStatus(string $id, string $gid, string $rid)
    {
        $this->checkAccess($id);
        [, $round] = $this->loadGameAndRound($id, $gid, $rid);

        $status = $this->getPostData(['status'])['status'];
        try {
            $this->rounds->changeStatus($round, $status);
        } catch (\DomainException $e) {
            $this->fail('warning', $e->getMessage(), "/spaces/{$id}/games/{$gid}");
        }

        ActivityLog::logSpace((int) $id, 'round.status_change', $this->getCurrentUserId(), 'round', (int) $rid, ['status' => $status, 'game_id' => (int) $gid]);

        $this->setFlash('success', 'Manche ' . RoundService::STATUS_LABELS[$status] . '.');
        $this->redirect("/spaces/{$id}/games/{$gid}");
    }

    /**
     * Supprimer une manche.
     */
    public function delete(string $id, string $gid, string $rid)
    {
        $this->checkAccess($id, ['admin', 'manager']);
        [, $round] = $this->loadGameAndRound($id, $gid, $rid, protectedVerb: 'supprimées');

        $this->rounds->delete($round);

        ActivityLog::logSpace((int) $id, 'round.delete', $this->getCurrentUserId(), 'round', (int) $rid, ['game_id' => (int) $gid]);

        $this->setFlash('success', 'Manche supprimée.');
        $this->redirect("/spaces/{$id}/games/{$gid}");
    }
}
