<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Competition;
use App\Models\Space;
use App\Services\Bracket;
use App\Support\SpaceAccess;
use Illuminate\Support\Facades\Gate;

/**
 * Tableau à élimination directe d'une compétition : consultation par les membres de
 * l'espace, création et arbitrage (lancement des parties, vainqueurs) par les organisateurs.
 */
class BracketController extends Controller
{
    /** @return array{0: array<string, mixed>, 1: array<string, mixed>, 2: array<string, mixed>} espace, membre, compétition */
    private function context(string $id, string $cid): array
    {
        $this->requireAuth();
        $this->checkUserRestriction('competitions_participation', null, '/spaces/' . $id);
        $space = (new Space())->findRow((int) $id);
        $member = $space ? SpaceAccess::checkSpaceAccess((int) $id, $this->getCurrentUserId()) : null;
        if (!$space || !$member) {
            $this->setFlash('danger', 'Accès non autorisé.');
            $this->redirect('/spaces');
        }
        $competition = (new Competition())->findWithDetails((int) $cid);
        if (!$competition || (int) $competition['space_id'] !== (int) $id) {
            $this->setFlash('danger', 'Compétition introuvable.');
            $this->redirect("/spaces/{$id}/competitions");
        }

        return [$space, $member, $competition];
    }

    /** @return array<string, mixed> compétition */
    private function staffContext(string $id, string $cid): array
    {
        [, , $competition] = $this->context($id, $cid);
        if (Gate::denies('competition.organize')) {
            $this->setFlash('danger', 'Vous n\'avez pas les permissions nécessaires.');
            $this->redirect("/spaces/{$id}/competitions/{$cid}/bracket");
        }

        return $competition;
    }

    private function back(string $id, string $cid, string $anchor = ''): never
    {
        $this->redirect("/spaces/{$id}/competitions/{$cid}/bracket" . $anchor);
    }

    public function show(string $id, string $cid)
    {
        [$space, $member, $competition] = $this->context($id, $cid);
        $bracket = Bracket::view((int) $cid);
        $isStaff = Gate::allows('competition.organize');

        return $this->render('competitions/bracket', [
            'title'            => 'Tableau — ' . $competition['name'],
            'currentSpace'     => $space,
            'spaceRole'        => $member['role'],
            'activeMenu'       => 'competitions',
            'competition'      => $competition,
            'bracket'          => $bracket,
            'isStaff'          => $isStaff,
            'allowedGameTypes' => $isStaff ? (new Competition())->getAllowedGameTypes((int) $cid) : [],
            'seeds'            => $isStaff && $bracket === null ? Bracket::seededPlayers((int) $cid, (int) $id) : [],
        ]);
    }

    public function generate(string $id, string $cid)
    {
        $competition = $this->staffContext($id, $cid);
        if ($competition['status'] === 'closed') {
            $this->setFlash('danger', 'La compétition est clôturée.');
            $this->back($id, $cid);
        }
        $post = $this->request()->post();
        try {
            Bracket::generate((int) $cid, (int) $id, (int) ($post['game_type_id'] ?? 0), !empty($post['third_place']), $this->getCurrentUserId());
        } catch (\DomainException $e) {
            $this->setFlash('danger', $e->getMessage());
            $this->back($id, $cid);
        }
        ActivityLog::logCompetition((int) $cid, 'competition.bracket_created', $this->getCurrentUserId(), 'competition', (int) $cid);
        $this->setFlash('success', 'Tableau créé : les têtes de série suivent le classement de l\'espace.');
        $this->back($id, $cid);
    }

    public function delete(string $id, string $cid)
    {
        $this->staffContext($id, $cid);
        Bracket::delete((int) $cid);
        ActivityLog::logCompetition((int) $cid, 'competition.bracket_deleted', $this->getCurrentUserId(), 'competition', (int) $cid);
        $this->setFlash('success', 'Tableau supprimé. Les parties déjà jouées restent dans la compétition.');
        $this->back($id, $cid);
    }

    public function start(string $id, string $cid, string $mid)
    {
        $this->staffContext($id, $cid);
        try {
            $gameId = Bracket::startGame((int) $cid, (int) $mid, $this->getCurrentUserId());
        } catch (\DomainException $e) {
            $this->setFlash('danger', $e->getMessage());
            $this->back($id, $cid, '#match-' . (int) $mid);
        }
        ActivityLog::logSpace((int) $id, 'game.create', $this->getCurrentUserId(), 'game', $gameId, ['bracket_match' => (int) $mid]);
        $this->setFlash('success', 'Partie lancée : le vainqueur sera qualifié automatiquement à la fin de la partie.');
        $this->redirect("/spaces/{$id}/games/{$gameId}");
    }

    public function winner(string $id, string $cid, string $mid)
    {
        $this->staffContext($id, $cid);
        $playerId = (int) ($this->request()->post()['player_id'] ?? 0);
        try {
            if ($playerId === 0) {
                Bracket::clearWinner((int) $cid, (int) $mid);
                $this->setFlash('success', 'Résultat annulé.');
            } else {
                Bracket::setWinner((int) $cid, (int) $mid, $playerId);
                $this->setFlash('success', Bracket::playerName($playerId) . ' est qualifié(e).');
            }
        } catch (\DomainException $e) {
            $this->setFlash('danger', $e->getMessage());
        }
        ActivityLog::logCompetition((int) $cid, 'competition.bracket_result', $this->getCurrentUserId(), 'competition', (int) $cid, null, ['match' => (int) $mid, 'winner' => $playerId ?: null]);
        $this->back($id, $cid, '#match-' . (int) $mid);
    }
}
