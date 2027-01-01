<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Models\Player;
use App\Models\GameType;
use App\Models\Game;
use App\Models\Comment;

/**
 * API REST pour la recherche dans un espace.
 */
class SearchApiController extends ApiController
{
    /**
     * GET /api/search?q= — recherche dans tous les espaces du compte (sans les comptes
     * utilisateurs, réservés à l'administration du site).
     */
    public function global()
    {
        $this->requireAuth();
        $q = (string) ($this->request()->query('q') ?? '');

        $this->json(['success' => true] + (new \App\Services\GlobalSearch())->search((int) $this->userId, $q, false));
    }

    /**
     * GET /api/spaces/{id}/search?q=...
     */
    public function index(string $id)
    {
        $this->requireAuth();
        $this->checkSpaceAccess((int) $id);

        $query = trim($this->request()->query()['q'] ?? '');
        $searchTerm = '%' . $query . '%';
        $spaceId = (int) $id;

        // Joueurs
        $players = $this->searchPlayers($spaceId, $searchTerm);

        // Types de jeux
        $gameTypes = $this->searchGameTypes($spaceId, $searchTerm);

        // Parties
        $games = $this->searchGames($spaceId, $searchTerm);

        // Commentaires
        $comments = $this->searchComments($spaceId, $searchTerm);

        $this->json([
            'success'    => true,
            'query'      => $query,
            'results'    => [
                'players'    => $players,
                'game_types' => $gameTypes,
                'games'      => $games,
                'comments'   => $comments,
            ],
            'total' => count($players) + count($gameTypes) + count($games) + count($comments),
        ]);
    }

    private function searchPlayers(int $spaceId, string $term): array
    {
        $model = new Player();
        $all = $model->findBySpace($spaceId);
        return array_values(array_filter($all, fn($p) => stripos($p['name'], trim($term, '%')) !== false));
    }

    private function searchGameTypes(int $spaceId, string $term): array
    {
        $model = new GameType();
        $all = $model->findBySpace($spaceId);
        $search = trim($term, '%');
        return array_values(array_filter($all, fn($g) =>
            stripos($g['name'], $search) !== false ||
            stripos($g['description'] ?? '', $search) !== false
        ));
    }

    private function searchGames(int $spaceId, string $term): array
    {
        $model = new Game();
        $result = $model->findBySpace($spaceId, 1, 100, []);
        $search = trim($term, '%');
        return array_values(array_filter($result['data'], fn($g) =>
            stripos($g['game_type_name'] ?? '', $search) !== false ||
            stripos($g['notes'] ?? '', $search) !== false
        ));
    }

    private function searchComments(int $spaceId, string $term): array
    {
        return Comment::rows(Comment::query()
            ->from('comments as c')
            ->join('users as u', 'u.id', '=', 'c.user_id')
            ->join('games as g', 'g.id', '=', 'c.game_id')
            ->where('g.space_id', $spaceId)
            ->where('c.content', 'like', $term)
            ->orderByDesc('c.created_at')
            ->limit(20)
            ->select('c.id', 'c.content', 'c.created_at', 'u.username', 'c.game_id')
            ->toBase()
            ->get());
    }
}
