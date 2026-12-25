<?php

declare(strict_types=1);

namespace App\Models;

use App\Realtime\Realtime;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;


/**
 * Modèle InteractiveGameSession — sessions de jeux en ligne (morpion, yams…).
 */
class InteractiveGameSession extends Model
{
    protected $table = 'interactive_game_sessions';

    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class);
    }

    public function players(): HasMany
    {
        return $this->hasMany(InteractiveGamePlayer::class, 'session_id');
    }

    private function addPlayer(int $sessionId, int $userId, int $playerNumber): void
    {
        InteractiveGamePlayer::query()->insert(['session_id' => $sessionId, 'user_id' => $userId, 'player_number' => $playerNumber]);
    }

    /**
     * Change le statut d'une session créée par $userId si elle est dans l'un des statuts attendus.
     */
    private function transitionOwned(int $id, int $userId, array $fromStatuses, array $values): bool
    {
        $changed = $this->q()
            ->whereKey($id)
            ->where('created_by', $userId)
            ->whereIn('status', $fromStatuses)
            ->update($values + ['updated_at' => now()]) > 0;
        if ($changed) {
            Realtime::play($id);
        }

        return $changed;
    }

    /**
     * Toute mise à jour de la session (coup joué, arrivée d'un joueur, fin) est signalée aux joueurs.
     */
    public function updateRow(int $id, array $data): bool
    {
        parent::updateRow($id, $data);
        Realtime::play($id);

        return true;
    }

    /** Tailles de grille disponibles pour le morpion. */
    /** Tailles de grille disponibles pour le morpion avec alignements possibles. */
    public const MORPION_GRIDS = [
        3 => ['label' => '3×3', 'aligns' => [3]],
        4 => ['label' => '4×4', 'aligns' => [3, 4]],
        5 => ['label' => '5×5', 'aligns' => [3, 4]],
    ];

    /** Jeux disponibles avec leurs métadonnées. */
    public const GAMES = [
        'morpion' => [
            'name'        => 'Morpion',
            'icon'        => '❌⭕',
            'description' => 'Alignez vos symboles pour gagner ! Plusieurs tailles de grille disponibles.',
            'min_players' => 2,
            'max_players' => 2,
        ],
        'yams' => [
            'name'        => 'YAMS',
            'icon'        => '🎲',
            'description' => 'Lancez 5 dés et réalisez les meilleures combinaisons !',
            'min_players' => 1,
            'max_players' => 4,
        ],
    ];

    /**
     * Retourne l'état initial du jeu selon la clé.
     */
    public static function initialState(string $gameKey, int $maxPlayers = 2, int $gridSize = 3, int $alignCount = 3): array
    {
        return match ($gameKey) {
            'morpion' => self::initialMorpionState($gridSize, $alignCount),
            'yams' => self::initialYamsState($maxPlayers),
            default => [],
        };
    }

    private static function initialMorpionState(int $gridSize, int $alignCount): array
    {
        $grid = self::MORPION_GRIDS[$gridSize] ?? self::MORPION_GRIDS[3];
        if (!in_array($alignCount, $grid['aligns'], true)) {
            $alignCount = $grid['aligns'][0];
        }
        return [
            'board'       => array_fill(0, $gridSize * $gridSize, null),
            'moves'       => 0,
            'grid_size'   => $gridSize,
            'align_count' => $alignCount,
        ];
    }

    private static function initialYamsState(int $maxPlayers): array
    {
        $scores = [];
        for ($i = 1; $i <= $maxPlayers; $i++) {
            $scores["player{$i}"] = [];
        }
        return [
            'scores'       => $scores,
            'current_dice' => [1, 1, 1, 1, 1],
            'kept'         => [false, false, false, false, false],
            'rolls_left'   => 3,
            'round'        => 1,
            'max_rounds'   => 13,
        ];
    }

    /**
     * Crée une nouvelle session.
     */
    /**
     * Retourne l'ID de l'utilisateur robot.
     */
    public function getBotUserId(): ?int
    {
        $id = User::query()->where('is_bot', 1)->value('id');
        return $id !== null ? (int) $id : null;
    }

    /**
     * Crée une nouvelle session.
     */
    public function createSession(int $spaceId, string $gameKey, int $userId, int $maxPlayers = 2, bool $vsBot = false, ?string $botDifficulty = null, int $gridSize = 3, int $alignCount = 3, ?int $lobbyId = null): int
    {
        if ($vsBot) {
            $maxPlayers = 2;
        }
        $state = self::initialState($gameKey, $maxPlayers, $gridSize, $alignCount);

        if ($vsBot) {
            $state['vs_bot'] = true;
            if ($botDifficulty !== null) {
                $state['bot_difficulty'] = $botDifficulty;
            }
        }

        $isSolo = (!$vsBot && $maxPlayers <= 1);
        $status = ($isSolo || $vsBot) ? 'in_progress' : 'waiting';

        $sessionId = $this->insertRow([
            'space_id'     => $spaceId,
            'lobby_id'     => $lobbyId,
            'game_key'     => $gameKey,
            'max_players'  => $maxPlayers,
            'status'       => $status,
            'created_by'   => $userId,
            'player1_id'   => $userId,
            'current_turn' => $userId,
            'game_state'   => json_encode($state),
        ]);

        // Inscrire le créateur comme joueur 1
        $this->addPlayer($sessionId, $userId, 1);

        // Ajouter le robot comme joueur 2
        if ($vsBot) {
            $botUserId = $this->getBotUserId();
            if ($botUserId) {
                $this->addPlayer($sessionId, $botUserId, 2);
            }
        }

        return $sessionId;
    }

    /**
     * Rejoindre une session en attente.
     */
    public function joinSession(int $sessionId, int $userId): bool
    {
        $session = $this->findRow($sessionId);
        if (!$session || $session['status'] !== 'waiting') {
            return false;
        }

        // Vérifier si déjà inscrit
        if (InteractiveGamePlayer::query()->where(['session_id' => $sessionId, 'user_id' => $userId])->exists()) {
            return false;
        }

        // Compter les joueurs actuels
        $currentCount = InteractiveGamePlayer::query()->where('session_id', $sessionId)->count();
        $maxPlayers = (int) $session['max_players'];

        if ($currentCount >= $maxPlayers) {
            return false;
        }

        $playerNumber = $currentCount + 1;

        $this->addPlayer($sessionId, $userId, $playerNumber);

        // Mettre à jour game_state si nécessaire (YAMS : ajouter les scores)
        $state = json_decode($session['game_state'], true);
        $playerKey = 'player' . $playerNumber;
        if ($session['game_key'] === 'yams' && !isset($state['scores'][$playerKey])) {
            $state['scores'][$playerKey] = [];
        }

        // Si la session est pleine, la démarrer
        $values = ['game_state' => json_encode($state), 'updated_at' => now()];
        if ($currentCount + 1 >= $maxPlayers) {
            $values += ['player2_id' => $userId, 'status' => 'in_progress'];
        }
        $this->updateRow($sessionId, $values);

        return true;
    }

    /**
     * Récupère une session avec les joueurs.
     */
    public function findWithPlayers(int $id): ?array
    {
        $row = static::row($this->q('s')
            ->leftJoin('users as uw', 'uw.id', '=', 's.winner_id')
            ->where('s.id', $id)
            ->select('s.*', 'uw.username as winner_name'));
        if (!$row) {
            return null;
        }

        $row['game_state'] = json_decode($row['game_state'], true);

        // Charger les joueurs
        $row['players'] = static::rows(InteractiveGamePlayer::query()
            ->from('interactive_game_players as igp')
            ->join('users as u', 'u.id', '=', 'igp.user_id')
            ->where('igp.session_id', $id)
            ->orderBy('igp.player_number')
            ->select('igp.player_number', 'igp.user_id', 'u.username', 'u.is_bot'));

        return $row;
    }

    /**
     * Liste les sessions d'un espace (actives d'abord).
     */
    public function findBySpace(int $spaceId, ?string $gameKey = null): array
    {
        return static::rows($this->q('s')
            ->join('users as uc', 'uc.id', '=', 's.created_by')
            ->leftJoin('users as uw', 'uw.id', '=', 's.winner_id')
            ->leftJoin('interactive_game_players as igp', 'igp.session_id', '=', 's.id')
            ->leftJoin('users as u', 'u.id', '=', 'igp.user_id')
            ->where('s.space_id', $spaceId)
            ->when($gameKey !== null, fn ($q) => $q->where('s.game_key', $gameKey))
            ->groupBy('s.id')
            ->select('s.*', 'uc.username as creator_name', 'uw.username as winner_name')
            ->selectRaw("GROUP_CONCAT(u.username ORDER BY igp.player_number SEPARATOR ', ') AS player_names")
            ->selectRaw('GROUP_CONCAT(igp.user_id ORDER BY igp.player_number) AS player_user_ids')
            ->selectRaw('COUNT(igp.id) AS player_count')
            ->orderByRaw("FIELD(s.status, 'waiting', 'in_progress', 'paused', 'completed', 'cancelled')")
            ->orderByDesc('s.updated_at')
            ->limit(50));
    }

    /**
     * Met à jour l'état du jeu.
     */
    public function updateState(int $id, array $state, ?int $currentTurn = null): void
    {
        $this->updateRow($id, ['game_state' => json_encode($state), 'current_turn' => $currentTurn, 'updated_at' => now()]);
    }

    /**
     * Termine une session.
     */
    public function endSession(int $id, ?int $winnerId, string $status = 'completed'): void
    {
        $this->updateRow($id, ['status' => $status, 'winner_id' => $winnerId, 'ended_at' => now(), 'updated_at' => now()]);
    }

    /**
     * Annule une session (par le créateur).
     */
    public function cancelSession(int $id, int $userId): bool
    {
        return $this->transitionOwned($id, $userId, ['waiting', 'in_progress', 'paused'], ['status' => 'cancelled', 'ended_at' => now()]);
    }

    /**
     * Vérifie si un utilisateur a déjà une session non terminée dans un espace.
     */
    public function hasActiveSession(int $spaceId, int $userId): ?array
    {
        return static::row($this->q('s')
            ->join('interactive_game_players as igp', 'igp.session_id', '=', 's.id')
            ->where('s.space_id', $spaceId)
            ->where('igp.user_id', $userId)
            ->whereIn('s.status', ['waiting', 'in_progress', 'paused'])
            ->select('s.id', 's.game_key', 's.status'));
    }

    /**
     * Met en pause une session (par le créateur).
     */
    public function pauseSession(int $id, int $userId): bool
    {
        return $this->transitionOwned($id, $userId, ['in_progress'], ['status' => 'paused']);
    }

    /**
     * Reprend une session en pause (par le créateur).
     */
    public function resumeSession(int $id, int $userId): bool
    {
        return $this->transitionOwned($id, $userId, ['paused'], ['status' => 'in_progress']);
    }
}
