<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Models\ActivityLog;
use App\Models\Competition;
use App\Services\CompetitionScreen;
use App\Services\CompetitionStatistics;
use Illuminate\Support\Facades\Gate;

/**
 * API REST mobile pour les competitions d'un espace.
 */
class CompetitionApiController extends ApiController
{
    /**
     * GET /api/spaces/{id}/competitions
     */
    public function index(string $id)
    {
        $this->requireAuth();
        $this->checkSpaceAccess((int) $id);

        $competitionModel = new Competition();
        $rows = $competitionModel->findBySpace((int) $id);

        $competitions = array_map(static function (array $row): array {
            return [
                'id' => (int) $row['id'],
                'space_id' => (int) $row['space_id'],
                'name' => (string) $row['name'],
                'description' => $row['description'] ?? null,
                'status' => (string) $row['status'],
                'starts_at' => $row['starts_at'] ?? null,
                'ends_at' => $row['ends_at'] ?? null,
                'created_by' => isset($row['created_by']) ? (int) $row['created_by'] : null,
                'creator_name' => $row['creator_name'] ?? null,
                'session_count' => isset($row['session_count']) ? (int) $row['session_count'] : 0,
            ];
        }, $rows);

        $this->json([
            'success' => true,
            'competitions' => $competitions,
            'total' => count($competitions),
        ]);
    }

    /**
     * GET /api/spaces/{id}/competitions/{cid}
     */
    public function show(string $id, string $cid)
    {
        $this->requireAuth();
        $this->checkSpaceAccess((int) $id);

        $competitionModel = new Competition();
        $competition = $competitionModel->findWithDetails((int) $cid);

        if (!$competition || (int) $competition['space_id'] !== (int) $id) {
            $this->error('Compétition introuvable.', 404);
        }

        $canOrganize = Gate::allows('competition.organize');
        $registeredPlayers = $competitionModel->getRegisteredPlayers((int) $cid);
        $statistics = new CompetitionStatistics();
        ['played' => $playedByPlayer, 'won' => $wonByPlayer] = $statistics->roundTallies((int) $cid);

        $participants = array_map(static function (array $player) use ($playedByPlayer, $wonByPlayer): array {
            $playerId = (int) $player['id'];
            $roundsPlayed = (int) ($playedByPlayer[$playerId] ?? 0);
            $roundsWon = (int) ($wonByPlayer[$playerId] ?? 0);

            return [
                'player_id' => $playerId,
                'name' => (string) $player['name'],
                'linked_username' => $player['linked_username'] ?? null,
                'rounds_played' => $roundsPlayed,
                'rounds_won' => $roundsWon,
                'win_rate' => $roundsPlayed > 0 ? round(($roundsWon * 100) / $roundsPlayed, 1) : 0.0,
            ];
        }, $registeredPlayers);

        usort($participants, static function (array $a, array $b): int {
            if ($b['rounds_won'] !== $a['rounds_won']) {
                return $b['rounds_won'] <=> $a['rounds_won'];
            }
            if ($b['win_rate'] !== $a['win_rate']) {
                return $b['win_rate'] <=> $a['win_rate'];
            }
            return strcmp((string) $a['name'], (string) $b['name']);
        });

        $gameStats = $statistics->gameStats((int) $cid);
        $roundStats = $statistics->roundStats((int) $cid);

        $participantCount = count($participants);
        $totalRoundsPlayedByParticipants = 0;
        $totalWinRate = 0.0;
        foreach ($participants as $participant) {
            $totalRoundsPlayedByParticipants += (int) $participant['rounds_played'];
            $totalWinRate += (float) $participant['win_rate'];
        }

        $completedGames = (int) ($gameStats['completed_games'] ?? 0);
        $totalPlaySeconds = (int) ($roundStats['total_play_seconds'] ?? 0);

        $stats = [
            'total_games' => (int) ($gameStats['total_games'] ?? 0),
            'completed_games' => $completedGames,
            'total_rounds' => (int) ($roundStats['total_rounds'] ?? 0),
            'total_play_seconds' => $totalPlaySeconds,
            'avg_play_seconds_per_game' => $completedGames > 0 ? (int) round($totalPlaySeconds / $completedGames) : 0,
            'avg_rounds_per_competitor' => $participantCount > 0 ? round($totalRoundsPlayedByParticipants / $participantCount, 2) : 0.0,
            'avg_win_rate' => $participantCount > 0 ? round($totalWinRate / $participantCount, 1) : 0.0,
        ];

        $this->json([
            'success' => true,
            'competition' => [
                'id' => (int) $competition['id'],
                'space_id' => (int) $competition['space_id'],
                'name' => (string) $competition['name'],
                'description' => $competition['description'] ?? null,
                'status' => (string) $competition['status'],
                'starts_at' => $competition['starts_at'] ?? null,
                'ends_at' => $competition['ends_at'] ?? null,
                'created_by' => isset($competition['created_by']) ? (int) $competition['created_by'] : null,
                'creator_name' => $competition['creator_name'] ?? null,
                'session_count' => isset($competition['session_count']) ? (int) $competition['session_count'] : 0,
            ],
            'participants' => $participants,
            'stats' => $stats,
            'can_organize' => $canOrganize,
            'has_bracket' => \App\Services\Bracket::settings((int) $cid) !== null,
            'screen_url' => $canOrganize ? self::screenUrl($competition['screen_token'] ?? null) : null,
        ]);
    }

    private static function screenUrl(?string $token): ?string
    {
        return $token ? rtrim((string) config('app.url'), '/') . '/screen/' . $token : null;
    }

    /** @return array<string, mixed> compétition, pour un organisateur */
    private function competitionForStaff(string $id, string $cid): array
    {
        $this->requireAuth();
        $this->checkSpaceAccess((int) $id);
        if (Gate::denies('competition.organize')) {
            $this->error('Vous n\'avez pas les permissions nécessaires.', 403);
        }
        $competition = (new Competition())->findRow((int) $cid);
        if (!$competition || (int) $competition['space_id'] !== (int) $id) {
            $this->error('Compétition introuvable.', 404);
        }

        return $competition;
    }

    /**
     * POST /api/spaces/{id}/competitions/{cid}/screen — crée ou régénère le lien d'écran géant.
     */
    public function generateScreen(string $id, string $cid)
    {
        $competition = $this->competitionForStaff($id, $cid);
        $regenerate = !empty($competition['screen_token']);
        $token = CompetitionScreen::newToken();
        (new Competition())->updateRow((int) $cid, ['screen_token' => $token]);
        ActivityLog::logCompetition((int) $cid, $regenerate ? 'competition.screen_regenerated' : 'competition.screen_enabled', $this->userId, 'competition', (int) $cid);
        $this->json(['success' => true, 'screen_url' => self::screenUrl($token)]);
    }

    /**
     * DELETE /api/spaces/{id}/competitions/{cid}/screen — désactive le lien.
     */
    public function revokeScreen(string $id, string $cid)
    {
        $this->competitionForStaff($id, $cid);
        (new Competition())->updateRow((int) $cid, ['screen_token' => null]);
        ActivityLog::logCompetition((int) $cid, 'competition.screen_disabled', $this->userId, 'competition', (int) $cid);
        $this->json(['success' => true, 'screen_url' => null]);
    }
}
