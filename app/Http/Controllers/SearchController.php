<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\SpaceAccess;
use App\Models\Comment;
use App\Models\Game;
use App\Models\GameType;
use App\Models\Player;
use App\Models\Space;

/**
 * Contrôleur de recherche dans un espace.
 */
class SearchController extends Controller
{
    private Space $spaceModel;

    public function __construct()
    {
        $this->spaceModel = new Space();
    }

    /**
     * Page de recherche avec résultats.
     */
    public function index(string $id)
    {
        $this->requireAuth();
        $space = $this->spaceModel->findRow((int) $id);
        if (!$space) {
            $this->setFlash('danger', 'Espace introuvable.');
            $this->redirect('/spaces');
            return;
        }
        $member = SpaceAccess::checkSpaceAccess((int) $id, $this->getCurrentUserId());
        if (!$member) {
            $this->setFlash('danger', 'Accès non autorisé.');
            $this->redirect('/spaces');
            return;
        }

        $query = trim($this->request()->query()['q'] ?? '');
        $results = [];

        if (strlen($query) >= 2) {
            $results = $this->search((int) $id, $query);
        }

        return $this->render('search/index', [
            'title'        => 'Recherche',
            'currentSpace' => $space,
            'spaceRole'    => $member['role'],
            'activeMenu'   => 'search',
            'query'        => $query,
            'results'      => $results,
        ]);
    }

    /**
     * Effectue la recherche dans les différentes tables de l'espace.
     */
    private function search(int $spaceId, string $query): array
    {
        $like = '%' . $query . '%';

        $players = Player::rows(Player::query()
            ->where('space_id', $spaceId)
            ->whereNull('deleted_at')
            ->where('name', 'like', $like)
            ->orderBy('name')
            ->limit(20)
            ->select('id', 'name')
            ->selectRaw("'player' AS type, NULL AS extra")
            ->toBase()
            ->get());

        $gameTypes = GameType::rows(GameType::query()
            ->where('space_id', $spaceId)
            ->where(fn ($q) => $q->where('name', 'like', $like)->orWhere('description', 'like', $like))
            ->orderBy('name')
            ->limit(20)
            ->select('id', 'name')
            ->selectRaw("'game_type' AS type, description AS extra")
            ->toBase()
            ->get());

        $games = Game::rows(Game::query()
            ->from('games as g')
            ->join('game_types as gt', 'gt.id', '=', 'g.game_type_id')
            ->where('g.space_id', $spaceId)
            ->where(fn ($q) => $q->where('gt.name', 'like', $like)->orWhere('g.notes', 'like', $like))
            ->orderByDesc('g.created_at')
            ->limit(20)
            ->select('g.id', 'gt.name as name', 'g.status')
            ->selectRaw("'game' AS type, DATE_FORMAT(g.created_at, '%d/%m/%Y') AS game_date")
            ->toBase()
            ->get());
        foreach ($games as &$game) {
            $game['extra'] = game_status_label($game['status']) . ' - ' . $game['game_date'];
        }
        unset($game);

        $comments = Comment::rows(Comment::query()
            ->from('comments as c')
            ->join('users as u', 'u.id', '=', 'c.user_id')
            ->join('games as g', 'g.id', '=', 'c.game_id')
            ->where('g.space_id', $spaceId)
            ->where('c.content', 'like', $like)
            ->orderByDesc('c.created_at')
            ->limit(20)
            ->select('c.game_id as id', 'u.username as extra')
            ->selectRaw("SUBSTRING(c.content, 1, 80) AS name, 'comment' AS type")
            ->toBase()
            ->get());

        return array_merge($players, $gameTypes, $games, $comments);
    }
}
