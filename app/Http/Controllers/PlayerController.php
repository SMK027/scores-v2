<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\SpaceAccess;
use App\Models\Player;
use App\Models\Space;
use App\Models\SpaceMember;
use App\Models\User;
use App\Models\ActivityLog;
use App\Services\RoundTally;
use App\Http\Requests\PlayerRequest;

/**
 * Contrôleur des joueurs.
 */
class PlayerController extends Controller
{
    private Player $playerModel;
    private Space $spaceModel;
    private SpaceMember $spaceMemberModel;

    public function __construct()
    {
        $this->playerModel = new Player();
        $this->spaceModel = new Space();
        $this->spaceMemberModel = new SpaceMember();
    }

    private function checkAccess(string $spaceId, array $roles = ['admin', 'manager', 'member', 'guest']): array
    {
        $this->requireAuth();
        $space = $this->spaceModel->findRow((int) $spaceId);
        if (!$space) {
            $this->setFlash('danger', 'Espace introuvable.');
            $this->redirect('/spaces');
        }
        $member = SpaceAccess::checkSpaceAccess((int) $spaceId, $this->getCurrentUserId(), $roles);
        if (!$member) {
            $this->setFlash('danger', 'Accès non autorisé.');
            $this->redirect('/spaces');
        }
        return ['space' => $space, 'member' => $member];
    }

    /**
     * Liste les joueurs.
     */
    public function index(string $id)
    {
        $ctx = $this->checkAccess($id);
        $players = $this->playerModel->findBySpace((int) $id);

        // Calculer les stats par manches (rounds) pour chaque joueur
        $range = \App\Models\Season::resolve((int) $id, $this->request()->query('season'));
        ['played' => $played, 'won' => $won] = RoundTally::count('space_id', (int) $id, $range['from_day'], $range['to_day']);
        foreach ($players as &$player) {
            $pid = (int) $player['id'];
            $player['rounds_played'] = $played[$pid] ?? 0;
            $player['rounds_won']    = $won[$pid] ?? 0;
        }
        unset($player);

        // Vérifier si l'utilisateur courant est déjà raccordé
        $currentUserId = $this->getCurrentUserId();
        $isLinked = $this->playerModel->isUserLinkedInSpace((int) $id, $currentUserId);

        return $this->render('players/index', [
            'title'        => 'Joueurs',
            'currentSpace' => $ctx['space'],
            'spaceRole'    => $ctx['member']['role'],
            'activeMenu'   => 'players',
            'players'      => $players,
            'isLinked'     => $isLinked,
            'seasons'        => (new \App\Models\Season())->findBySpace((int) $id),
            'selectedSeason' => $range['season'],
        ]);
    }

    /**
     * Un joueur ne peut être raccordé qu'à un membre de l'espace.
     */
    private function requireSpaceMember(int $spaceId, int $userId, string $redirectUrl): void
    {
        if (!$this->spaceMemberModel->isMember($spaceId, $userId)) {
            $this->setFlash('danger', 'Ce compte n\'est pas membre de l\'espace.');
            $this->redirect($redirectUrl);
        }
    }

    /**
     * Formulaire de création.
     */
    public function createForm(string $id)
    {
        $ctx = $this->checkAccess($id, ['admin', 'manager']);

        $members = $this->spaceMemberModel->findBySpace((int) $id);
        $linkedUserIds = $this->playerModel->getLinkedUserIds((int) $id);

        return $this->render('players/create', [
            'title'         => 'Ajouter un joueur',
            'currentSpace'  => $ctx['space'],
            'spaceRole'     => $ctx['member']['role'],
            'activeMenu'    => 'players',
            'members'       => $members,
            'linkedUserIds' => $linkedUserIds,
        ]);
    }

    /**
     * Traite la création.
     */
    public function create(string $id)
    {
        $ctx = $this->checkAccess($id, ['admin', 'manager']);

        $data = $this->form(PlayerRequest::class)->validated();

        $createData = [
            'space_id' => (int) $id,
            'name'     => $data['name'],
        ];

        if (!empty($data['user_id'])) {
            $userId = (int) $data['user_id'];
            $this->requireSpaceMember((int) $id, $userId, "/spaces/{$id}/players/create");
            if ($this->playerModel->isUserLinkedInSpace((int) $id, $userId)) {
                $this->setFlash('danger', 'Ce compte est déjà raccordé à un autre joueur dans cet espace.');
                $this->redirect("/spaces/{$id}/players/create");
                return;
            }
            $createData['user_id'] = $userId;
        }

        $this->playerModel->insertRow($createData);

        ActivityLog::logSpace((int) $id, 'player.create', $this->getCurrentUserId(), 'player', null, ['name' => $data['name']]);

        $this->setFlash('success', 'Joueur ajouté.');
        $this->redirect("/spaces/{$id}/players");
    }

    /**
     * Formulaire d'édition.
     */
    public function editForm(string $id, string $pid)
    {
        $ctx = $this->checkAccess($id, ['admin', 'manager']);
        $player = $this->playerModel->findActiveByIdInSpace((int) $pid, (int) $id);

        if (!$player) {
            $this->setFlash('danger', 'Joueur introuvable.');
            $this->redirect("/spaces/{$id}/players");
        }

        $members = $this->spaceMemberModel->findBySpace((int) $id);
        $linkedUserIds = $this->playerModel->getLinkedUserIds((int) $id, (int) $pid);

        return $this->render('players/edit', [
            'title'         => 'Modifier le joueur',
            'currentSpace'  => $ctx['space'],
            'spaceRole'     => $ctx['member']['role'],
            'activeMenu'    => 'players',
            'player'        => $player,
            'members'       => $members,
            'linkedUserIds' => $linkedUserIds,
        ]);
    }

    /**
     * Traite la modification.
     */
    public function update(string $id, string $pid)
    {
        $ctx = $this->checkAccess($id, ['admin', 'manager']);

        $player = $this->playerModel->findActiveByIdInSpace((int) $pid, (int) $id);
        if (!$player) {
            $this->setFlash('danger', 'Joueur introuvable.');
            $this->redirect("/spaces/{$id}/players");
            return;
        }

        $data = $this->form(PlayerRequest::class)->validated();

        $updateData = ['name' => $data['name']];
        if (!empty($data['user_id'])) {
            $userId = (int) $data['user_id'];
            $this->requireSpaceMember((int) $id, $userId, "/spaces/{$id}/players/{$pid}/edit");
            if ($this->playerModel->isUserLinkedInSpace((int) $id, $userId, (int) $pid)) {
                $this->setFlash('danger', 'Ce compte est déjà raccordé à un autre joueur dans cet espace.');
                $this->redirect("/spaces/{$id}/players/{$pid}/edit");
                return;
            }
            $updateData['user_id'] = $userId;
        } else {
            $updateData['user_id'] = null;
        }

        $this->playerModel->updateRow((int) $pid, $updateData);

        ActivityLog::logSpace((int) $id, 'player.update', $this->getCurrentUserId(), 'player', (int) $pid, ['name' => $data['name']]);

        $this->setFlash('success', 'Joueur mis à jour.');
        $this->redirect("/spaces/{$id}/players");
    }

    /**
     * Supprime un joueur.
     */
    public function delete(string $id, string $pid)
    {
        $ctx = $this->checkAccess($id, ['admin', 'manager']);

        $player = $this->playerModel->findActiveByIdInSpace((int) $pid, (int) $id);
        if (!$player) {
            $this->setFlash('danger', 'Joueur introuvable.');
            $this->redirect("/spaces/{$id}/players");
            return;
        }

        ActivityLog::logSpace((int) $id, 'player.delete', $this->getCurrentUserId(), 'player', (int) $pid);

        $this->playerModel->softDelete((int) $pid);
        $this->setFlash('success', 'Joueur supprimé.');
        $this->redirect("/spaces/{$id}/players");
    }

    /**
     * Permet à un membre de se raccorder à un joueur existant non lié.
     */
    public function linkSelf(string $id, string $pid)
    {
        $ctx = $this->checkAccess($id);

        $currentUserId = $this->getCurrentUserId();

        // Vérifier que l'utilisateur n'est pas déjà raccordé
        if ($this->playerModel->isUserLinkedInSpace((int) $id, $currentUserId)) {
            $this->setFlash('danger', 'Vous êtes déjà raccordé à un joueur dans cet espace.');
            $this->redirect("/spaces/{$id}/players");
            return;
        }

        $player = $this->playerModel->findActiveByIdInSpace((int) $pid, (int) $id);
        if (!$player) {
            $this->setFlash('danger', 'Joueur introuvable.');
            $this->redirect("/spaces/{$id}/players");
            return;
        }

        // Le joueur ne doit pas déjà être lié à un autre compte
        if (!empty($player['user_id'])) {
            $this->setFlash('danger', 'Ce joueur est déjà raccordé à un compte.');
            $this->redirect("/spaces/{$id}/players");
            return;
        }

        $this->playerModel->updateRow((int) $pid, ['user_id' => $currentUserId]);

        ActivityLog::logSpace((int) $id, 'player.link_self', $currentUserId, 'player', (int) $pid, [
            'player_name' => $player['name'],
        ]);

        $this->setFlash('success', "Vous êtes maintenant raccordé au joueur « {$player['name']} ».");
        $this->redirect("/spaces/{$id}/players");
    }
}
