<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Models\Game;
use App\Models\Player;
use App\Models\GameType;
use App\Models\Round;
use App\Models\GamePlayer;

/**
 * API REST pour les statistiques d'un espace.
 */
class StatApiController extends ApiController
{
    /**
     * GET /api/spaces/{id}/seasons — saisons (la plus récente d'abord) avec leur podium ;
     * ?season={sid} ajoute le classement complet de cette saison.
     */
    public function seasons(string $id)
    {
        $this->requireAuth();
        $this->checkSpaceAccess((int) $id);

        $seasons = (new \App\Models\Season())->findBySpace((int) $id);
        foreach ($seasons as &$season) {
            $season['podium'] = $season['state'] === 'upcoming' ? [] : array_slice(\App\Http\Controllers\SeasonController::standings((int) $id, $season), 0, 3);
        }
        unset($season);

        $payload = ['success' => true, 'seasons' => $seasons];
        $range = \App\Models\Season::resolve((int) $id, $this->request()->query('season'));
        if ($range['season'] !== null) {
            $payload['standings'] = \App\Http\Controllers\SeasonController::standings((int) $id, $range['season']);
        }
        $this->json($payload);
    }

    /**
     * POST /api/spaces/{id}/seasons — body { name, starts_on, ends_on } (gestionnaires).
     */
    public function createSeason(string $id)
    {
        $this->saveSeason((int) $id, null);
    }

    /**
     * PUT /api/spaces/{id}/seasons/{sid} — body { name, starts_on, ends_on } (gestionnaires).
     */
    public function updateSeason(string $id, string $sid)
    {
        $this->saveSeason((int) $id, (int) $sid);
    }

    private function saveSeason(int $spaceId, ?int $seasonId): never
    {
        $this->requireAuth();
        $this->checkSpaceAccess($spaceId, ['admin', 'manager']);
        $model = new \App\Models\Season();
        if ($seasonId !== null && $model->findInSpace($spaceId, $seasonId) === null) {
            $this->error('Saison introuvable.', 404);
        }

        $body = $this->getJsonBody();
        $data = [
            'name'      => trim((string) ($body['name'] ?? '')),
            'starts_on' => (string) ($body['starts_on'] ?? ''),
            'ends_on'   => (string) ($body['ends_on'] ?? ''),
        ];
        $error = $model->validationError($spaceId, $data['name'], $data['starts_on'], $data['ends_on'], $seasonId);
        if ($error !== null) {
            $this->error($error, 422);
        }

        $created = $seasonId === null;
        if ($seasonId === null) {
            $seasonId = $model->insertRow($data + ['space_id' => $spaceId, 'created_by' => $this->userId]);
            \App\Models\ActivityLog::logSpace($spaceId, 'season.create', $this->userId, 'season', $seasonId, $data);
        } else {
            $model->updateRow($seasonId, $data);
            \App\Models\ActivityLog::logSpace($spaceId, 'season.update', $this->userId, 'season', $seasonId, $data);
        }

        $season = $model->findBySpace($spaceId);
        $season = array_values(array_filter($season, static fn (array $s): bool => (int) $s['id'] === $seasonId))[0] ?? null;
        $this->json(['success' => true, 'season' => $season], $created ? 201 : 200);
    }

    /**
     * DELETE /api/spaces/{id}/seasons/{sid} — les parties ne sont pas touchées (gestionnaires).
     */
    public function deleteSeason(string $id, string $sid)
    {
        $this->requireAuth();
        $this->checkSpaceAccess((int) $id, ['admin', 'manager']);
        $model = new \App\Models\Season();
        $season = $model->findInSpace((int) $id, (int) $sid);
        if ($season === null) {
            $this->error('Saison introuvable.', 404);
        }
        $model->deleteRow((int) $sid);
        \App\Models\ActivityLog::logSpace((int) $id, 'season.delete', $this->userId, 'season', (int) $sid, ['name' => $season['name']]);
        $this->json(['success' => true]);
    }

    /**
     * GET /api/spaces/{id}/records — records de l'espace (par type de jeu et globaux).
     */
    public function records(string $id)
    {
        $this->requireAuth();
        $this->checkSpaceAccess((int) $id);

        $this->json([
            'success' => true,
            'records' => (function () use ($id) {
                $range = \App\Models\Season::resolve((int) $id, $this->request()->query('season'));

                return (new \App\Services\SpaceRecords())->cached((int) $id, $range['from'], $range['to']);
            })(),
        ]);
    }

    /**
     * GET /api/spaces/{id}/stats
     */
    public function index(string $id)
    {
        $this->requireAuth();
        $this->checkSpaceAccess((int) $id);

        $gameModel = new Game();
        $playerModel = new Player();
        $gameTypeModel = new GameType();
        $roundModel = new Round();
        $gamePlayerModel = new GamePlayer();

        // Vue d'ensemble
        $games = $gameModel->findBySpace((int) $id, 1, 1000, []);
        $totalGames = $games['total'];
        $players = $playerModel->findBySpace((int) $id);
        $gameTypes = $gameTypeModel->findBySpace((int) $id);

        // Compter les manches
        $totalRounds = 0;
        $completedGames = 0;
        foreach ($games['data'] as $g) {
            if ($g['status'] === 'completed') {
                $completedGames++;
            }
        }

        // Top joueurs (via findWithStats pour chaque joueur)
        $topPlayers = [];
        foreach ($players as $player) {
            $stats = $playerModel->findWithStats((int) $player['id']);
            if ($stats) {
                $topPlayers[] = $stats;
            }
        }

        // Trier par win_count DESC
        usort($topPlayers, fn($a, $b) => ($b['win_count'] ?? 0) <=> ($a['win_count'] ?? 0));
        $topPlayers = array_slice($topPlayers, 0, 10);

        // Statistiques par type de jeu
        $statsByGameType = [];
        foreach ($gameTypes as $gt) {
            $filtered = $gameModel->findBySpace((int) $id, 1, 1000, ['game_type_id' => $gt['id']]);
            $statsByGameType[] = [
                'game_type' => $gt,
                'total_games' => $filtered['total'],
            ];
        }

        // Parties récentes terminées
        $recentCompleted = [];
        foreach ($games['data'] as $g) {
            if ($g['status'] === 'completed') {
                $recentCompleted[] = $g;
            }
            if (count($recentCompleted) >= 5) break;
        }

        $this->json([
            'success' => true,
            'overview' => [
                'total_games'     => $totalGames,
                'completed_games' => $completedGames,
                'total_players'   => count($players),
                'total_game_types' => count($gameTypes),
            ],
            'top_players'       => $topPlayers,
            'stats_by_game_type' => $statsByGameType,
            'recent_completed'  => $recentCompleted,
        ]);
    }
}
