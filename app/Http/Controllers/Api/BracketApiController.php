<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Models\ActivityLog;
use App\Models\Competition;
use App\Services\Bracket;
use Illuminate\Support\Facades\Gate;

/**
 * API mobile du tableau à élimination directe : consultation par les membres de l'espace,
 * création et arbitrage par les organisateurs (mêmes règles que BracketController).
 */
class BracketApiController extends ApiController
{
    /** @return array<string, mixed> compétition */
    private function competition(string $id, string $cid, bool $organize = false): array
    {
        $this->requireAuth();
        $this->checkUserRestriction('competitions_participation');
        $this->checkSpaceAccess((int) $id);
        $competition = (new Competition())->findWithDetails((int) $cid);
        if (!$competition || (int) $competition['space_id'] !== (int) $id) {
            $this->error('Compétition introuvable.', 404);
        }
        if ($organize && Gate::denies('competition.organize')) {
            $this->error('Vous n\'avez pas les permissions nécessaires.', 403);
        }

        return $competition;
    }

    /** Tableau complet, plus ce qu'il faut à un organisateur pour le créer. */
    private function payload(string $id, string $cid): array
    {
        $isStaff = Gate::allows('competition.organize');
        $bracket = Bracket::view((int) $cid);

        return [
            'success'            => true,
            'bracket'            => $bracket,
            'can_organize'       => $isStaff,
            'allowed_game_types' => $isStaff ? array_map(static fn (array $t): array => ['id' => (int) $t['id'], 'name' => (string) $t['name']],
                (new Competition())->getAllowedGameTypes((int) $cid)) : [],
            'seeds'              => $isStaff && $bracket === null ? Bracket::seededPlayers((int) $cid, (int) $id) : [],
        ];
    }

    /**
     * GET /api/spaces/{id}/competitions/{cid}/bracket
     */
    public function show(string $id, string $cid)
    {
        $this->competition($id, $cid);
        $this->json($this->payload($id, $cid));
    }

    /**
     * POST /api/spaces/{id}/competitions/{cid}/bracket — body { game_type_id, third_place }
     */
    public function generate(string $id, string $cid)
    {
        $competition = $this->competition($id, $cid, true);
        if ($competition['status'] === 'closed') {
            $this->error('La compétition est clôturée.', 409);
        }
        $body = $this->getJsonBody();
        try {
            Bracket::generate((int) $cid, (int) $id, (int) ($body['game_type_id'] ?? 0), !empty($body['third_place']), $this->userId);
        } catch (\DomainException $e) {
            $this->error($e->getMessage(), 422);
        }
        ActivityLog::logCompetition((int) $cid, 'competition.bracket_created', $this->userId, 'competition', (int) $cid);
        $this->json($this->payload($id, $cid), 201);
    }

    /**
     * DELETE /api/spaces/{id}/competitions/{cid}/bracket — les parties jouées restent.
     */
    public function delete(string $id, string $cid)
    {
        $this->competition($id, $cid, true);
        Bracket::delete((int) $cid);
        ActivityLog::logCompetition((int) $cid, 'competition.bracket_deleted', $this->userId, 'competition', (int) $cid);
        $this->json($this->payload($id, $cid));
    }

    /**
     * POST /api/spaces/{id}/competitions/{cid}/bracket/matches/{mid}/start — crée la partie du match.
     */
    public function start(string $id, string $cid, string $mid)
    {
        $this->competition($id, $cid, true);
        try {
            $gameId = Bracket::startGame((int) $cid, (int) $mid, $this->userId);
        } catch (\DomainException $e) {
            $this->error($e->getMessage(), 422);
        }
        ActivityLog::logSpace((int) $id, 'game.create', $this->userId, 'game', $gameId, ['bracket_match' => (int) $mid]);
        $this->json(['game_id' => $gameId] + $this->payload($id, $cid), 201);
    }

    /**
     * POST /api/spaces/{id}/competitions/{cid}/bracket/matches/{mid}/winner — body { player_id } (0 : annule).
     */
    public function winner(string $id, string $cid, string $mid)
    {
        $this->competition($id, $cid, true);
        $playerId = (int) ($this->getJsonBody()['player_id'] ?? 0);
        try {
            if ($playerId === 0) {
                Bracket::clearWinner((int) $cid, (int) $mid);
            } else {
                Bracket::setWinner((int) $cid, (int) $mid, $playerId);
            }
        } catch (\DomainException $e) {
            $this->error($e->getMessage(), 422);
        }
        ActivityLog::logCompetition((int) $cid, 'competition.bracket_result', $this->userId, 'competition', (int) $cid, null, ['match' => (int) $mid, 'winner' => $playerId ?: null]);
        $this->json($this->payload($id, $cid));
    }
}
