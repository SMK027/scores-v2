<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;


/**
 * Modèle GamePlayer - Joueurs participant à une partie.
 */
class GamePlayer extends Model
{
    protected $table = 'game_players';

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class);
    }

    /**
     * Vérifie qu'aucun joueur lié à un compte restreint n'est ajouté à la partie.
     *
     * @throws \DomainException
     */
    private function assertEligiblePlayers(int $gameId, array $playerIds): void
    {
        if (empty($playerIds)) {
            return;
        }

        $game = static::row(Game::query()->whereKey($gameId)->select('competition_id', 'space_id'));
        if (!$game) {
            return;
        }

        $isCompetitionGame = !empty($game['competition_id']);
        $spaceId = (int) ($game['space_id'] ?? 0);

        $normalizedIds = array_values(array_unique(array_map('intval', $playerIds)));
        if (empty($normalizedIds)) {
            return;
        }

        $players = static::rows(Player::query()
            ->where('space_id', $spaceId)
            ->whereNull('deleted_at')
            ->whereIn('id', $normalizedIds)
            ->select('id', 'name', 'user_id'));

        if (count($players) !== count($normalizedIds)) {
            throw new \DomainException('Un ou plusieurs joueurs sont indisponibles pour cette partie.');
        }

        $userModel = new User();
        $blockedGameParticipation = [];
        $blockedCompetitionParticipation = [];
        foreach ($players as $player) {
            $userId = (int) ($player['user_id'] ?? 0);
            if ($userId <= 0) {
                continue;
            }

            if ($userModel->isRestricted($userId, 'games_participation')) {
                $blockedGameParticipation[] = (string) $player['name'];
                continue;
            }

            if ($isCompetitionGame && $userModel->isRestricted($userId, 'competitions_participation')) {
                $blockedCompetitionParticipation[] = (string) $player['name'];
            }
        }

        if (!empty($blockedGameParticipation)) {
            throw new \DomainException(
                'Impossible de rattacher à une partie : ' . implode(', ', $blockedGameParticipation) . '.'
            );
        }

        if (!empty($blockedCompetitionParticipation)) {
            throw new \DomainException(
                'Impossible de rattacher à une partie de compétition : ' . implode(', ', $blockedCompetitionParticipation) . '.'
            );
        }
    }

    /**
     * Récupère les joueurs d'une partie avec leurs scores.
     */
    public function findByGame(int $gameId): array
    {
        return static::rows($this->q('gp')
            ->join('players as p', 'p.id', '=', 'gp.player_id')
            ->where('gp.game_id', $gameId)
            ->orderByRaw('gp.`rank` IS NULL')
            ->orderBy('gp.rank')
            ->orderByDesc('gp.total_score')
            ->select('gp.*', 'p.name as player_name'));
    }

    /**
     * Ajoute des joueurs à une partie.
     */
    public function addPlayers(int $gameId, array $playerIds): void
    {
        $this->assertEligiblePlayers($gameId, $playerIds);

        foreach ($playerIds as $playerId) {
            $this->insertRow([
                'game_id'   => $gameId,
                'player_id' => (int) $playerId,
            ]);
        }
    }

    /**
     * Supprime tous les joueurs d'une partie.
     */
    public function removeAllByGame(int $gameId): void
    {
        $this->q()->where('game_id', $gameId)->delete();
    }
}
