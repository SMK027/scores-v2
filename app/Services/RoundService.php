<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\GameType;
use App\Models\Round;
use App\Models\RoundPause;
use App\Models\RoundScore;
use Illuminate\Support\Facades\DB;

/**
 * Règles métier des manches, communes aux espaces (web, API) et à l'arbitrage
 * (session web, API mobile). Les contrôleurs gardent l'accès et la réponse ;
 * une règle non respectée lève une \DomainException au message affichable.
 */
class RoundService
{
    public const STATUSES = ['in_progress', 'paused', 'completed'];

    public const STATUS_LABELS = [
        'in_progress' => 'reprise',
        'paused'      => 'mise en pause',
        'completed'   => 'terminée',
    ];

    public function __construct(
        private readonly Round $rounds = new Round(),
        private readonly RoundScore $scores = new RoundScore(),
        private readonly RoundPause $pauses = new RoundPause(),
        private readonly Game $games = new Game(),
    ) {
    }

    /**
     * Ajoute une manche en cours à une partie ouverte.
     *
     * @throws \DomainException
     */
    public function create(array $game, ?string $notes = null): int
    {
        $this->assertGameOpen($game);
        \App\Services\CompetitionScreen::touchGame((int) $game['id']);

        return $this->rounds->createForGame((int) $game['id'], $notes);
    }

    /**
     * Ajoute une manche déjà terminée, d'une durée égale à la moyenne du type de jeu.
     *
     * @return array{id: int, duration: int}
     * @throws \DomainException
     */
    public function createWithAverageDuration(array $game, ?string $notes = null): array
    {
        $this->assertGameOpen($game);
        if ($this->rounds->hasActiveRound((int) $game['id'])) {
            throw new \DomainException('Terminez la manche en cours avant d\'en créer une nouvelle.');
        }

        $average = (new GameType())->getAverageRoundDuration((int) $game['game_type_id']);
        if ($average === null || $average <= 0) {
            throw new \DomainException('Aucune durée moyenne disponible pour ce type de jeu.');
        }

        $id = $this->rounds->createForGameWithDuration((int) $game['id'], (int) $average, $notes);
        $this->games->recalculateTotals((int) $game['id']);

        return ['id' => $id, 'duration' => (int) $average];
    }

    /**
     * Enregistre les scores d'une manche et la termine si besoin.
     * $game doit venir de Game::findWithDetails() (win_condition).
     * Sans score (hors victoire/défaite), rien n'est modifié.
     *
     * @param  array<int|string, mixed>  $scores
     * @param  int  $measuredDuration  Durée mesurée côté client (mode hors ligne), en secondes
     * @return bool Vrai si la manche était déjà terminée (correction)
     */
    public function saveScores(array $game, array $round, array $scores, int $measuredDuration = 0): bool
    {
        $wasCompleted = $round['status'] === 'completed';
        $winCondition = (string) $game['win_condition'];
        $scores = $this->participantScores((int) $game['id'], $scores);
        if (empty($scores) && $winCondition !== 'win_loss') {
            return $wasCompleted;
        }

        DB::transaction(function () use ($game, $round, $scores, $winCondition, $wasCompleted, $measuredDuration): void {
            $roundId = (int) $round['id'];
            $this->scores->saveScores($roundId, $scores, $winCondition, (int) $game['id']);

            if (!$wasCompleted) {
                $this->pauses->endAllOpenPauses($roundId);
                $this->rounds->updateStatus($roundId, 'completed');
                if ($measuredDuration > 0) {
                    $this->rounds->backfillStartedAt($roundId, $measuredDuration);
                }
            }

            $this->games->recalculateTotals((int) $game['id']);
        });

        return $wasCompleted;
    }

    /**
     * Change le statut d'une manche (pause, reprise, fin) en tenant le journal des pauses.
     *
     * @throws \DomainException
     */
    public function changeStatus(array $round, string $status): void
    {
        if (!in_array($status, self::STATUSES, true)) {
            throw new \DomainException('Statut invalide.');
        }
        if ($status === 'paused' && $round['status'] !== 'in_progress') {
            throw new \DomainException('Seule une manche en cours peut être mise en pause.');
        }
        if ($status === 'in_progress' && $round['status'] !== 'paused') {
            throw new \DomainException('Seule une manche en pause peut être reprise.');
        }

        $roundId = (int) $round['id'];
        DB::transaction(function () use ($round, $roundId, $status): void {
            match ($status) {
                'paused'      => $this->pauses->startPause($roundId),
                'in_progress' => $this->pauses->endPause($roundId),
                'completed'   => $this->pauses->endAllOpenPauses($roundId),
            };
            $this->rounds->updateStatus($roundId, $status);

            if ($status === 'completed') {
                $this->games->recalculateTotals((int) $round['game_id']);
            }
        });
    }

    /**
     * Supprime une manche, renumérote les suivantes et recalcule les totaux.
     */
    public function delete(array $round): void
    {
        $roundId = (int) $round['id'];
        $gameId = (int) $round['game_id'];

        DB::transaction(function () use ($roundId, $gameId): void {
            $this->pauses->endAllOpenPauses($roundId);
            $this->rounds->deleteWithScores($roundId);
            $this->rounds->renumberRounds($gameId);
            $this->games->recalculateTotals($gameId);
        });
    }

    /**
     * Termine une partie.
     *
     * @throws \DomainException
     */
    public function completeGame(array $game): void
    {
        if ($game['status'] === 'completed') {
            throw new \DomainException('Cette partie est déjà terminée.');
        }

        $this->games->updateRow((int) $game['id'], ['status' => 'completed', 'ended_at' => now()]);
        $this->games->recalculateTotals((int) $game['id']);
    }

    /**
     * Ne garde que les scores des joueurs de la partie ; une valeur non numérique est refusée.
     *
     * @param  array<int|string, mixed>  $scores
     * @return array<int, string|int|float>
     * @throws \DomainException
     */
    private function participantScores(int $gameId, array $scores): array
    {
        $participants = array_flip(array_map('intval', Game::column(GamePlayer::query()->where('game_id', $gameId), 'player_id')));

        $kept = [];
        foreach ($scores as $playerId => $score) {
            if (!isset($participants[(int) $playerId])) {
                continue;
            }
            if ($score !== '' && $score !== null && !is_numeric($score)) {
                throw new \DomainException('Score invalide : une valeur numérique est attendue.');
            }
            $kept[(int) $playerId] = $score;
        }

        return $kept;
    }

    /**
     * @throws \DomainException
     */
    private function assertGameOpen(array $game): void
    {
        if (!in_array($game['status'], ['in_progress', 'paused'], true)) {
            throw new \DomainException('Impossible d\'ajouter une manche à cette partie.');
        }
    }
}
