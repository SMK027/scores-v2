<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Notification;
use Illuminate\Support\Facades\DB;

/**
 * Notifications d'événements de jeu : fin de partie et matchs de tableau à élimination.
 *
 * Les fins de partie sont relevées pendant la requête (le classement n'est calculé qu'après le
 * changement de statut) puis notifiées en fin de requête, avant l'envoi des push et emails
 * (GameEvents::register doit précéder Notifier::register). Seuls les joueurs raccordés à un
 * compte sont prévenus, jamais l'auteur de l'action.
 */
class GameEvents
{
    /** @var array<int, true> */
    private static array $completed = [];

    public static function register(): void
    {
        self::$completed = [];
        app()->terminating(static fn () => self::flush());
    }

    public static function gameCompleted(int $gameId): void
    {
        self::$completed[$gameId] = true;
    }

    public static function flush(): void
    {
        $ids = array_keys(self::$completed);
        self::$completed = [];
        foreach ($ids as $gameId) {
            self::notifyCompleted($gameId);
        }
    }

    private static function actor(): ?int
    {
        $id = auth()->id();

        return $id !== null ? (int) $id : null;
    }

    private static function format(float $score): string
    {
        return rtrim(rtrim(number_format($score, 2, ',', ' '), '0'), ',');
    }

    public static function notifyCompleted(int $gameId): void
    {
        $game = DB::table('games as g')->join('game_types as gt', 'gt.id', '=', 'g.game_type_id')
            ->where('g.id', $gameId)->where('g.status', 'completed')
            ->first(['g.id', 'g.space_id', 'gt.name as type_name']);
        if ($game === null) {
            return;
        }
        $players = DB::table('game_players as gp')->join('players as p', 'p.id', '=', 'gp.player_id')
            ->where('gp.game_id', $gameId)->orderByRaw('gp.`rank` IS NULL')->orderBy('gp.rank')
            ->get(['p.name', 'p.user_id', 'gp.rank', 'gp.is_winner', 'gp.total_score']);
        $winners = $players->where('is_winner', 1)->pluck('name')->all();
        $count = $players->count();
        $actor = self::actor();
        $url = '/spaces/' . (int) $game->space_id . '/games/' . (int) $game->id;

        foreach ($players as $player) {
            if ($player->user_id === null || (int) $player->user_id === $actor) {
                continue;
            }
            $place = match (true) {
                (int) $player->is_winner === 1 => count($winners) > 1 ? 'Victoire partagée' : 'Victoire !',
                $player->rank !== null => 'Vous terminez ' . (int) $player->rank . ((int) $player->rank === 1 ? 'er' : 'e') . ' sur ' . $count,
                default => 'Partie terminée',
            };
            $message = $place . ' — ' . self::format((float) $player->total_score) . ' pt(s).'
                . ($winners !== [] && (int) $player->is_winner !== 1 ? ' Vainqueur : ' . implode(', ', $winners) . '.' : '');
            (new Notification())->createForUser((int) $player->user_id, Notification::TYPE_GAME_COMPLETED,
                '🎲 ' . $game->type_name . ' terminée', $message, $url, ['space_id' => (int) $game->space_id, 'game_id' => (int) $game->id]);
        }
    }

    /**
     * Match de tableau prêt : chaque joueur raccordé connaît son adversaire.
     *
     * @param array<string, mixed> $match ligne bracket_matches avec player1_id et player2_id
     */
    public static function bracketMatchReady(array $match, string $roundName): void
    {
        $competition = DB::table('competitions')->where('id', $match['competition_id'])->first(['id', 'space_id', 'name']);
        if ($competition === null) {
            return;
        }
        $players = DB::table('players')->whereIn('id', [(int) $match['player1_id'], (int) $match['player2_id']])->get(['id', 'name', 'user_id'])->keyBy('id');
        foreach ([[1, 2], [2, 1]] as [$me, $other]) {
            $player = $players[(int) $match["player{$me}_id"]] ?? null;
            $opponent = $players[(int) $match["player{$other}_id"]] ?? null;
            if ($player === null || $opponent === null || $player->user_id === null || (int) $player->user_id === self::actor()) {
                continue;
            }
            (new Notification())->createForUser((int) $player->user_id, Notification::TYPE_COMPETITION_MATCH,
                '🏆 ' . $roundName . ' — ' . $competition->name,
                'Votre prochain match vous oppose à ' . $opponent->name . '.',
                '/spaces/' . (int) $competition->space_id . '/competitions/' . (int) $competition->id . '/bracket#match-' . (int) $match['id'],
                ['space_id' => (int) $competition->space_id, 'competition_id' => (int) $competition->id]);
        }
    }

    /** Résultat d'un match de tableau : qualification ou élimination. */
    public static function bracketResult(int $competitionId, int $winnerId, ?int $loserId, string $roundName, ?string $nextRound): void
    {
        $competition = DB::table('competitions')->where('id', $competitionId)->first(['id', 'space_id', 'name']);
        if ($competition === null) {
            return;
        }
        $players = DB::table('players')->whereIn('id', array_filter([$winnerId, $loserId]))->get(['id', 'name', 'user_id'])->keyBy('id');
        $url = '/spaces/' . (int) $competition->space_id . '/competitions/' . (int) $competition->id . '/bracket';
        $data = ['space_id' => (int) $competition->space_id, 'competition_id' => (int) $competition->id];
        $winner = $players[$winnerId] ?? null;
        if ($winner !== null && $winner->user_id !== null && (int) $winner->user_id !== self::actor()) {
            (new Notification())->createForUser((int) $winner->user_id, Notification::TYPE_COMPETITION_RESULT,
                '🏆 ' . $competition->name,
                $nextRound !== null ? "Vous remportez votre match ({$roundName}) et êtes qualifié(e) : {$nextRound}." : "Vous remportez le match : {$roundName} !",
                $url, $data);
        }
        $loser = $loserId !== null ? ($players[$loserId] ?? null) : null;
        if ($loser !== null && $loser->user_id !== null && (int) $loser->user_id !== self::actor()) {
            (new Notification())->createForUser((int) $loser->user_id, Notification::TYPE_COMPETITION_RESULT,
                '🏆 ' . $competition->name,
                "Vous perdez votre match ({$roundName}) contre " . ($winner->name ?? 'votre adversaire') . '.',
                $url, $data);
        }
    }
}
