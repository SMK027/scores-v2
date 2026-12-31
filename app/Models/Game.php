<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Support\Facades\DB;

use Illuminate\Database\Eloquent\Builder;

use Illuminate\Database\Eloquent\Relations\HasMany;

use Illuminate\Database\Eloquent\Relations\BelongsTo;


/**
 * Modèle Game - Parties de jeu.
 */
class Game extends Model
{
    protected $table = 'games';

    /** Partie supprimée ou déplacée (espace, type) : agrégats player_day_stats à recalculer. */
    public function updateRow(int $id, array $data): bool
    {
        $tracked = array_intersect_key($data, ['space_id' => true, 'game_type_id' => true]) !== [];
        if ($tracked) {
            \App\Services\PlayerStats::markGame($id);
        }
        $result = parent::updateRow($id, $data);
        if (array_key_exists('status', $data)) {
            \App\Services\CompetitionScreen::touchGame($id);
            if ($data['status'] === 'completed') {
                \App\Services\GameEvents::gameCompleted($id);
            }
        }
        if ($tracked) {
            \App\Services\PlayerStats::markGame($id);
        }

        return $result;
    }

    /** Nouvelle partie de compétition : écrans géants à rafraîchir. */
    public function insertRow(array $data): int
    {
        $id = parent::insertRow($data);
        if (!empty($data['competition_id'])) {
            \App\Services\CompetitionScreen::touchGame($id);
        }

        return $id;
    }

    public function deleteRow(int $id): bool
    {
        \App\Services\PlayerStats::markGame($id);
        \App\Services\CompetitionScreen::touchGame($id);

        return parent::deleteRow($id);
    }

    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class);
    }

    public function gameType(): BelongsTo
    {
        return $this->belongsTo(GameType::class);
    }

    public function competition(): BelongsTo
    {
        return $this->belongsTo(Competition::class);
    }

    public function participants(): HasMany
    {
        return $this->hasMany(GamePlayer::class);
    }

    public function rounds(): HasMany
    {
        return $this->hasMany(Round::class);
    }

    public function comments(): HasMany
    {
        return $this->hasMany(Comment::class);
    }

    /**
     * Récupère les parties récentes d'un espace.
     */
    public function getRecentBySpace(int $spaceId, int $limit = 5): array
    {
        return static::rows($this->q('g')
            ->join('game_types as gt', 'gt.id', '=', 'g.game_type_id')
            ->leftJoin('users as u', 'u.id', '=', 'g.created_by')
            ->select('g.*', 'gt.name as game_type_name', 'gt.win_condition', 'u.username as creator_name')
            ->selectSub(GamePlayer::query()->selectRaw('COUNT(*)')->whereColumn('game_players.game_id', 'g.id'), 'player_count')
            ->where('g.space_id', $spaceId)
            ->orderByDesc('g.created_at')
            ->limit($limit));
    }

    /**
     * Liste les parties d'un espace avec pagination.
     */
    public function findBySpace(int $spaceId, int $page = 1, int $perPage = 15, array $filters = []): array
    {
        $dateFrom = match ($filters['period'] ?? '') {
            'week'  => date('Y-m-d', strtotime('-7 days')),
            'month' => date('Y-m-d', strtotime('-30 days')),
            'year'  => date('Y-m-d', strtotime('-365 days')),
            default => null,
        };

        $filtered = $this->q('g')
            ->where('g.space_id', $spaceId)
            ->when(!empty($filters['status']), fn (Builder $q) => $q->where('g.status', $filters['status']))
            ->when(!empty($filters['game_type_id']), fn (Builder $q) => $q->where('g.game_type_id', $filters['game_type_id']))
            ->when($dateFrom !== null, fn (Builder $q) => $q->where('g.created_at', '>=', $dateFrom));

        $rows = (clone $filtered)
            ->join('game_types as gt', 'gt.id', '=', 'g.game_type_id')
            ->leftJoin('users as u', 'u.id', '=', 'g.created_by')
            ->select('g.*', 'gt.name as game_type_name', 'gt.win_condition', 'u.username as creator_name')
            ->selectSub(GamePlayer::query()->selectRaw('COUNT(*)')->whereColumn('game_players.game_id', 'g.id'), 'player_count')
            ->orderByDesc('g.created_at');

        return static::paginateRows($rows, $page, $perPage, $filtered);
    }

    /**
     * Récupère une partie avec tous les détails.
     */
    public function findWithDetails(int $id): ?array
    {
        return static::row($this->q('g')
            ->join('game_types as gt', 'gt.id', '=', 'g.game_type_id')
            ->leftJoin('users as u', 'u.id', '=', 'g.created_by')
            ->where('g.id', $id)
            ->select('g.*', 'gt.name as game_type_name', 'gt.win_condition', 'gt.description as game_type_description', 'u.username as creator_name'));
    }

    /**
     * Recalcule les totaux et détermine le gagnant.
     */
    public function recalculateTotals(int $gameId): void
    {
        // Appelé après toute saisie, correction ou suppression de manche : écrans géants à rafraîchir.
        \App\Services\CompetitionScreen::touchGame($gameId);

        $game = $this->findWithDetails($gameId);
        if (!$game) return;

        $winCondition = $game['win_condition'];

        // Total de chaque joueur = somme de ses scores de manche (nombre de victoires en win_loss,
        // somme des positions en ranking).
        $totals = RoundScore::query()
            ->join('rounds', 'rounds.id', '=', 'round_scores.round_id')
            ->where('rounds.game_id', $gameId)
            ->groupBy('round_scores.player_id')
            ->select('round_scores.player_id')
            ->selectRaw('SUM(round_scores.score) AS total')
            ->toBase()
            ->pluck('total', 'player_id');

        $players = static::rows(GamePlayer::query()->where('game_id', $gameId)->select('id', 'player_id'));
        foreach ($players as &$player) {
            $player['total_score'] = $totals[$player['player_id']] ?? 0;
        }
        unset($player);

        // Classement : plus petit total en tête pour ranking / lowest_score, plus grand sinon.
        $ascending = $winCondition === 'ranking' || $winCondition === 'lowest_score';
        usort($players, static fn (array $a, array $b): int => $ascending
            ? (float) $a['total_score'] <=> (float) $b['total_score']
            : (float) $b['total_score'] <=> (float) $a['total_score']);

        // Égalités : même rang, le suivant saute (1, 1, 3).
        $currentRank = 0;
        $lastScore = null;

        DB::transaction(function () use ($players, &$currentRank, &$lastScore): void {
            foreach ($players as $index => $player) {
                $score = (float) $player['total_score'];
                if ($lastScore === null || $score !== $lastScore) {
                    $currentRank = $index + 1;
                }
                $lastScore = $score;

                GamePlayer::query()->whereKey($player['id'])->update([
                    'total_score' => $player['total_score'],
                    'rank'        => $currentRank,
                    'is_winner'   => $currentRank === 1 ? 1 : 0,
                ]);
            }
        });

        // Match de tableau à élimination : le vainqueur unique est qualifié pour le tour suivant.
        if ($game['status'] === 'completed' && !empty($game['competition_id'])) {
            \App\Services\Bracket::onGameCompleted($gameId);
        }
    }

    /**
     * Calcule la durée totale de jeu d'une partie en secondes.
     * Durée = somme des durées brutes de chaque manche - somme des temps de pause.
     */
    public function calculateTotalPlayDuration(int $gameId): int
    {
        $roundModel = new Round();
        $roundPauseModel = new RoundPause();

        $rounds = $roundModel->findByGame($gameId);
        if (empty($rounds)) {
            return 0;
        }

        $roundIds = array_column($rounds, 'id');
        $pausesByRound = $roundPauseModel->getTotalPauseSecondsByRounds($roundIds);

        $totalPlay = 0;
        foreach ($rounds as $round) {
            $pauseSeconds = $pausesByRound[(int) $round['id']] ?? 0;
            $totalPlay += $roundModel->getPlayDurationSeconds($round, $pauseSeconds);
        }

        return $totalPlay;
    }

    /**
     * Compte le nombre de parties en cours (non complétées) pour un espace.
     */
    /**
     * Parties d'une compétition avec la session d'arbitrage et le nombre de joueurs.
     */
    public function findByCompetition(int $competitionId): array
    {
        return static::rows($this->q('g')
            ->join('game_types as gt', 'gt.id', '=', 'g.game_type_id')
            ->leftJoin('competition_sessions as cs', 'cs.id', '=', 'g.session_id')
            ->where('g.competition_id', $competitionId)
            ->select('g.*', 'gt.name as game_type_name', 'cs.session_number', 'cs.referee_name')
            ->selectSub(GamePlayer::query()->selectRaw('COUNT(*)')->whereColumn('game_players.game_id', 'g.id'), 'player_count')
            ->orderByDesc('g.created_at'));
    }

    /**
     * Détache les parties d'une compétition supprimée (elles restent dans l'espace).
     */
    public function detachFromCompetition(int $competitionId): void
    {
        $this->q()->where('competition_id', $competitionId)->update(['competition_id' => null, 'session_id' => null]);
    }

    public function countInProgressBySpace(int $spaceId): int
    {
        return $this->q()->where('space_id', $spaceId)->whereIn('status', ['pending', 'in_progress', 'paused'])->count();
    }

    /**
     * Parties d'une session d'arbitrage, avec nombre de joueurs et de manches.
     */
    public function findBySession(int $sessionId): array
    {
        return static::rows($this->q('g')
            ->join('game_types as gt', 'gt.id', '=', 'g.game_type_id')
            ->where('g.session_id', $sessionId)
            ->select('g.*', 'gt.name as game_type_name', 'gt.win_condition')
            ->selectSub(GamePlayer::query()->selectRaw('COUNT(*)')->whereColumn('game_players.game_id', 'g.id'), 'player_count')
            ->selectSub(Round::query()->selectRaw('COUNT(*)')->whereColumn('rounds.game_id', 'g.id'), 'round_count')
            ->orderByDesc('g.created_at'));
    }
}
