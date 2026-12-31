<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\BracketMatch;
use App\Models\Competition;
use App\Models\CompetitionBracket;
use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\GameType;
use App\Models\Model;
use App\Models\Player;
use Illuminate\Support\Facades\DB;

/**
 * Tableau à élimination directe d'une compétition.
 *
 * - Taille : puissance de 2 supérieure ou égale au nombre d'inscrits ; les places vides
 *   sont des exemptions attribuées aux meilleures têtes de série (qualifiées d'office).
 * - Têtes de série : classement de l'espace (manches gagnées, puis taux de victoire), les
 *   inscrits sans manche jouée en dernier ; placement classique (1 contre N, 2 contre N-1…)
 *   pour que les meilleurs ne se croisent qu'en fin de tableau.
 * - Match (tour r, position p) : son vainqueur va au tour r+1, position floor(p/2), place
 *   1 si p est pair, 2 sinon. La petite finale (option) occupe le dernier tour, position 1,
 *   et reçoit les perdants des demi-finales.
 * - Résultat : déduit de la partie liée quand elle se termine avec un seul vainqueur ; en
 *   cas d'égalité, d'abandon ou de forfait, le personnel désigne le vainqueur.
 */
class Bracket
{
    public const MAX_PLAYERS = 128;

    /** @return array<string, mixed>|null */
    public static function settings(int $competitionId): ?array
    {
        return Model::row(CompetitionBracket::query()->whereKey($competitionId));
    }

    /** Nombre de tours (finale comprise) pour une taille de tableau. */
    public static function roundCount(int $size): int
    {
        return (int) round(log($size, 2));
    }

    public static function roundName(int $round, int $rounds, bool $thirdPlace = false): string
    {
        if ($thirdPlace) {
            return 'Petite finale';
        }

        return match ($rounds - $round) {
            0 => 'Finale',
            1 => 'Demi-finales',
            2 => 'Quarts de finale',
            3 => 'Huitièmes de finale',
            default => '1/' . (2 ** ($rounds - $round)) . ' de finale',
        };
    }

    /**
     * Ordre des têtes de série sur les places du premier tour (1, 8, 4, 5, 2, 7, 3, 6 pour 8).
     *
     * @return list<int>
     */
    public static function seedOrder(int $size): array
    {
        $order = [1];
        while (count($order) < $size) {
            $next = [];
            $total = count($order) * 2 + 1;
            foreach ($order as $seed) {
                $next[] = $seed;
                $next[] = $total - $seed;
            }
            $order = $next;
        }

        return $order;
    }

    /**
     * Inscrits classés selon le classement de l'espace (tête de série 1 en premier).
     *
     * @return list<array{id: int, name: string}>
     */
    public static function seededPlayers(int $competitionId, int $spaceId): array
    {
        $registered = (new Competition())->getRegisteredPlayers($competitionId);
        ['played' => $played, 'won' => $won] = RoundTally::count('space_id', $spaceId);

        $players = array_map(static function (array $p) use ($played, $won): array {
            $id = (int) $p['id'];
            $roundsPlayed = $played[$id] ?? 0;
            $roundsWon = $won[$id] ?? 0;

            return [
                'id'     => $id,
                'name'   => (string) $p['name'],
                'played' => $roundsPlayed,
                'won'    => $roundsWon,
                'rate'   => $roundsPlayed > 0 ? $roundsWon / $roundsPlayed : 0.0,
            ];
        }, $registered);

        usort($players, static fn (array $a, array $b): int => [$b['played'] > 0, $b['won'], $b['rate'], $a['name'], $a['id']]
            <=> [$a['played'] > 0, $a['won'], $a['rate'], $b['name'], $b['id']]);

        return array_map(static fn (array $p): array => ['id' => $p['id'], 'name' => $p['name']], $players);
    }

    /**
     * Crée (ou recrée) le tableau. Les parties déjà jouées sont conservées dans la compétition.
     *
     * @throws \DomainException
     */
    public static function generate(int $competitionId, int $spaceId, int $gameTypeId, bool $thirdPlace, ?int $userId): void
    {
        $players = self::seededPlayers($competitionId, $spaceId);
        $count = count($players);
        if ($count < 2) {
            throw new \DomainException('Il faut au moins 2 joueurs inscrits pour créer un tableau.');
        }
        if ($count > self::MAX_PLAYERS) {
            throw new \DomainException('Le tableau est limité à ' . self::MAX_PLAYERS . ' joueurs.');
        }
        if (!in_array($gameTypeId, (new Competition())->getAllowedGameTypeIds($competitionId), true)) {
            throw new \DomainException('Ce type de jeu n\'est pas autorisé pour la compétition.');
        }
        $gameType = (new GameType())->findRow($gameTypeId);
        if ($gameType && (int) ($gameType['min_players'] ?? 1) > 2) {
            throw new \DomainException('Ce type de jeu se joue à plus de 2 joueurs : il ne convient pas à un tableau en duel.');
        }
        if ($gameType && $gameType['max_players'] !== null && (int) $gameType['max_players'] < 2) {
            throw new \DomainException('Ce type de jeu se joue seul : il ne convient pas à un tableau en duel.');
        }

        $size = 2;
        while ($size < $count) {
            $size *= 2;
        }
        $rounds = self::roundCount($size);
        // Petite finale : seulement si les deux demi-finales opposent de vrais adversaires (pas d'exemption).
        $thirdPlace = $thirdPlace && $count >= 4;
        $order = self::seedOrder($size);

        DB::transaction(function () use ($competitionId, $gameTypeId, $size, $rounds, $thirdPlace, $order, $players, $userId): void {
            BracketMatch::query()->where('competition_id', $competitionId)->delete();
            CompetitionBracket::query()->whereKey($competitionId)->delete();
            CompetitionBracket::query()->insert([
                'competition_id' => $competitionId,
                'game_type_id'   => $gameTypeId,
                'size'           => $size,
                'third_place'    => $thirdPlace,
                'created_by'     => $userId,
            ]);

            $rows = [];
            for ($round = 1; $round <= $rounds; $round++) {
                $matches = intdiv($size, 2 ** $round);
                for ($position = 0; $position < $matches; $position++) {
                    $row = ['competition_id' => $competitionId, 'round' => $round, 'position' => $position, 'is_third_place' => false,
                        'player1_id' => null, 'player2_id' => null, 'seed1' => null, 'seed2' => null];
                    if ($round === 1) {
                        foreach ([1, 2] as $slot) {
                            $seed = $order[$position * 2 + $slot - 1];
                            if (isset($players[$seed - 1])) {
                                $row["player{$slot}_id"] = $players[$seed - 1]['id'];
                                $row["seed{$slot}"] = $seed;
                            }
                        }
                    }
                    $rows[] = $row;
                }
            }
            if ($thirdPlace) {
                $rows[] = ['competition_id' => $competitionId, 'round' => $rounds, 'position' => 1, 'is_third_place' => true,
                    'player1_id' => null, 'player2_id' => null, 'seed1' => null, 'seed2' => null];
            }
            BracketMatch::query()->insert($rows);

            // Exemptions : le joueur seul au premier tour passe d'office.
            $byes = Model::rows(BracketMatch::query()->where('competition_id', $competitionId)->where('round', 1)
                ->where(fn ($q) => $q->whereNull('player1_id')->orWhereNull('player2_id')));
            foreach ($byes as $match) {
                $winner = $match['player1_id'] ?? $match['player2_id'];
                if ($winner !== null) {
                    self::applyWinner($match, (int) $winner, 'bye');
                }
            }
        });
        foreach (Model::rows(BracketMatch::query()->where('competition_id', $competitionId)
            ->whereNotNull('player1_id')->whereNotNull('player2_id')->whereNull('winner_id')) as $ready) {
            GameEvents::bracketMatchReady($ready, self::roundName((int) $ready['round'], $rounds, (bool) $ready['is_third_place']));
        }
    }

    public static function delete(int $competitionId): void
    {
        DB::transaction(function () use ($competitionId): void {
            BracketMatch::query()->where('competition_id', $competitionId)->delete();
            CompetitionBracket::query()->whereKey($competitionId)->delete();
        });
    }

    /**
     * Matchs du tableau groupés par tour, avec noms des joueurs et état de la partie liée.
     *
     * @return array{settings: array<string, mixed>, rounds: list<array{round: int, name: string, matches: list<array<string, mixed>>}>, third_place: ?array<string, mixed>, champion: ?array<string, mixed>, podium: list<array<string, mixed>>}|null
     */
    public static function view(int $competitionId): ?array
    {
        $settings = self::settings($competitionId);
        if ($settings === null) {
            return null;
        }
        $rounds = self::roundCount((int) $settings['size']);

        $matches = Model::rows(BracketMatch::query()->from('bracket_matches as m')
            ->leftJoin('players as p1', 'p1.id', '=', 'm.player1_id')
            ->leftJoin('players as p2', 'p2.id', '=', 'm.player2_id')
            ->leftJoin('games as g', 'g.id', '=', 'm.game_id')
            ->leftJoin('game_players as gp1', fn ($j) => $j->on('gp1.game_id', '=', 'm.game_id')->on('gp1.player_id', '=', 'm.player1_id'))
            ->leftJoin('game_players as gp2', fn ($j) => $j->on('gp2.game_id', '=', 'm.game_id')->on('gp2.player_id', '=', 'm.player2_id'))
            ->where('m.competition_id', $competitionId)
            ->orderBy('m.round')->orderBy('m.position')
            ->select('m.*', 'p1.name as player1_name', 'p2.name as player2_name', 'g.status as game_status',
                'gp1.total_score as score1', 'gp2.total_score as score2'));

        $byRound = [];
        $third = null;
        foreach ($matches as $match) {
            $match['state'] = self::state($match);
            $match['label'] = self::roundName((int) $match['round'], $rounds, (bool) $match['is_third_place']);
            if ($match['is_third_place']) {
                $third = $match;
                continue;
            }
            $byRound[(int) $match['round']][] = $match;
        }

        $list = [];
        foreach ($byRound as $round => $roundMatches) {
            $list[] = ['round' => $round, 'name' => self::roundName($round, $rounds), 'matches' => $roundMatches];
        }

        $final = $byRound[$rounds][0] ?? null;
        $podium = [];
        $champion = null;
        if ($final !== null && $final['winner_id'] !== null) {
            $champion = self::side($final, (int) $final['winner_id']);
            $podium[] = ['place' => 1] + $champion;
            $podium[] = ['place' => 2] + self::side($final, self::loserOf($final));
            if ($third !== null && $third['winner_id'] !== null) {
                $podium[] = ['place' => 3] + self::side($third, (int) $third['winner_id']);
            }
        }

        return ['settings' => $settings, 'rounds' => $list, 'third_place' => $third, 'champion' => $champion, 'podium' => $podium];
    }

    /** @param array<string, mixed> $match */
    private static function state(array $match): string
    {
        return match (true) {
            $match['winner_id'] !== null => $match['decided_by'] === 'bye' ? 'bye' : 'done',
            $match['game_id'] !== null => 'playing',
            $match['player1_id'] !== null && $match['player2_id'] !== null => 'ready',
            default => 'waiting',
        };
    }

    /**
     * @param  array<string, mixed>  $match
     * @return array{id: int, name: string}
     */
    private static function side(array $match, int $playerId): array
    {
        $slot = (int) $match['player1_id'] === $playerId ? 1 : 2;

        return ['id' => $playerId, 'name' => (string) ($match["player{$slot}_name"] ?? '')];
    }

    /** @param array<string, mixed> $match */
    private static function loserOf(array $match): int
    {
        return (int) $match['winner_id'] === (int) $match['player1_id'] ? (int) $match['player2_id'] : (int) $match['player1_id'];
    }

    /** @return array<string, mixed> */
    private static function findMatch(int $competitionId, int $matchId): array
    {
        $match = Model::row(BracketMatch::query()->whereKey($matchId)->where('competition_id', $competitionId));
        if ($match === null) {
            throw new \DomainException('Match introuvable.');
        }

        return $match;
    }

    /**
     * Lance la partie d'un match prêt (deux joueurs, pas encore de résultat).
     *
     * @throws \DomainException
     */
    public static function startGame(int $competitionId, int $matchId, ?int $userId): int
    {
        $match = self::findMatch($competitionId, $matchId);
        $settings = self::settings($competitionId);
        $competition = (new Competition())->findRow($competitionId);
        if ($settings === null || $competition === null) {
            throw new \DomainException('Tableau introuvable.');
        }
        if ($competition['status'] === 'closed') {
            throw new \DomainException('La compétition est clôturée.');
        }
        if ($match['winner_id'] !== null) {
            throw new \DomainException('Ce match a déjà un vainqueur.');
        }
        if ($match['game_id'] !== null) {
            throw new \DomainException('Une partie est déjà en cours pour ce match.');
        }
        if ($match['player1_id'] === null || $match['player2_id'] === null) {
            throw new \DomainException('Les deux adversaires ne sont pas encore connus.');
        }

        return DB::transaction(function () use ($match, $settings, $competition, $userId): int {
            $games = new Game();
            $gameId = $games->insertRow([
                'space_id'       => (int) $competition['space_id'],
                'competition_id' => (int) $competition['id'],
                'game_type_id'   => (int) $settings['game_type_id'],
                'status'         => 'in_progress',
                'started_at'     => now(),
                'notes'          => 'Tableau : ' . self::roundName((int) $match['round'], self::roundCount((int) $settings['size']), (bool) $match['is_third_place']),
                'created_by'     => $userId,
            ]);
            (new GamePlayer())->addPlayers($gameId, [(int) $match['player1_id'], (int) $match['player2_id']]);
            BracketMatch::query()->whereKey($match['id'])->update(['game_id' => $gameId]);

            return $gameId;
        });
    }

    /**
     * Partie terminée (ou corrigée après coup) : qualifie son vainqueur s'il est unique.
     * Sans effet pour une partie hors tableau ou une égalité.
     */
    public static function onGameCompleted(int $gameId): void
    {
        $match = Model::row(BracketMatch::query()->where('game_id', $gameId));
        if ($match === null || $match['player1_id'] === null || $match['player2_id'] === null) {
            return;
        }
        $winners = array_map('intval', Model::column(GamePlayer::query()->where('game_id', $gameId)->where('is_winner', 1)
            ->whereIn('player_id', [(int) $match['player1_id'], (int) $match['player2_id']]), 'player_id'));
        if (count($winners) !== 1 || ($match['winner_id'] !== null && (int) $match['winner_id'] === $winners[0])) {
            return;
        }
        try {
            self::setWinner((int) $match['competition_id'], (int) $match['id'], $winners[0], 'game');
        } catch (\DomainException) {
            // La suite du tableau a déjà été jouée : le personnel corrige à la main.
        }
    }

    /**
     * Désigne (ou corrige) le vainqueur d'un match et le qualifie pour la suite.
     *
     * @throws \DomainException
     */
    public static function setWinner(int $competitionId, int $matchId, int $playerId, string $decidedBy = 'manual'): void
    {
        $match = self::findMatch($competitionId, $matchId);
        if ($playerId !== (int) $match['player1_id'] && $playerId !== (int) $match['player2_id']) {
            throw new \DomainException('Ce joueur ne dispute pas ce match.');
        }
        if ($match['player1_id'] === null || $match['player2_id'] === null) {
            throw new \DomainException('Les deux adversaires ne sont pas encore connus.');
        }
        if ($match['decided_by'] === 'bye') {
            throw new \DomainException('Ce match est une exemption.');
        }

        $previousWinner = $match['winner_id'] !== null ? (int) $match['winner_id'] : null;
        DB::transaction(fn () => self::applyWinner($match, $playerId, $decidedBy));
        if ($previousWinner !== $playerId) {
            self::notifyResult($competitionId, $match, $playerId);
        }
    }

    /**
     * @param array<string, mixed> $match
     *
     * @throws \DomainException
     */
    private static function applyWinner(array $match, int $winnerId, string $decidedBy): void
    {
        $competitionId = (int) $match['competition_id'];
        $settings = self::settings($competitionId);
        $rounds = self::roundCount((int) ($settings['size'] ?? 2));
        $round = (int) $match['round'];
        $loserId = $winnerId === (int) $match['player1_id'] ? $match['player2_id'] : $match['player1_id'];

        // Places à remplir en aval : vainqueur au tour suivant, perdant de demi-finale en petite finale.
        $targets = [];
        if (!$match['is_third_place'] && $round < $rounds) {
            $position = intdiv((int) $match['position'], 2);
            $targets[] = [$round + 1, $position, (int) $match['position'] % 2 === 0 ? 1 : 2, $winnerId, false];
            if ($round === $rounds - 1 && !empty($settings['third_place'])) {
                $targets[] = [$rounds, 1, (int) $match['position'] % 2 === 0 ? 1 : 2, $loserId, true];
            }
        }

        $seedOf = static fn (?int $playerId): ?int => match (true) {
            $playerId === null => null,
            $playerId === (int) $match['player1_id'] => $match['seed1'] !== null ? (int) $match['seed1'] : null,
            default => $match['seed2'] !== null ? (int) $match['seed2'] : null,
        };

        foreach ($targets as [$targetRound, $position, $slot, $playerId, $third]) {
            $next = Model::row(BracketMatch::query()->where('competition_id', $competitionId)
                ->where('round', $targetRound)->where('position', $position)->where('is_third_place', $third)->lockForUpdate());
            if ($next === null) {
                continue;
            }
            $current = $next["player{$slot}_id"] !== null ? (int) $next["player{$slot}_id"] : null;
            if ($current !== $playerId && ($next['game_id'] !== null || $next['winner_id'] !== null)) {
                throw new \DomainException('Le match suivant (' . self::roundName($targetRound, $rounds, $third) . ') a déjà commencé : corrigez-le d\'abord.');
            }
            BracketMatch::query()->whereKey($next['id'])->update([
                "player{$slot}_id" => $playerId,
                "seed{$slot}"      => $seedOf($playerId !== null ? (int) $playerId : null),
            ]);
        }

        BracketMatch::query()->whereKey($match['id'])->update(['winner_id' => $winnerId, 'decided_by' => $decidedBy]);
    }

    /**
     * Annule le résultat d'un match (retire le qualifié du tour suivant) si la suite n'a pas commencé.
     *
     * @throws \DomainException
     */
    public static function clearWinner(int $competitionId, int $matchId): void
    {
        $match = self::findMatch($competitionId, $matchId);
        if ($match['winner_id'] === null) {
            return;
        }
        if ($match['decided_by'] === 'bye') {
            throw new \DomainException('Une exemption ne peut pas être annulée : recréez le tableau.');
        }
        $settings = self::settings($competitionId);
        $rounds = self::roundCount((int) ($settings['size'] ?? 2));
        $round = (int) $match['round'];

        DB::transaction(function () use ($match, $competitionId, $rounds, $round, $settings): void {
            if (!$match['is_third_place'] && $round < $rounds) {
                $slot = (int) $match['position'] % 2 === 0 ? 1 : 2;
                $targets = [[$round + 1, intdiv((int) $match['position'], 2), false]];
                if ($round === $rounds - 1 && !empty($settings['third_place'])) {
                    $targets[] = [$rounds, 1, true];
                }
                foreach ($targets as [$targetRound, $position, $third]) {
                    $next = Model::row(BracketMatch::query()->where('competition_id', $competitionId)
                        ->where('round', $targetRound)->where('position', $position)->where('is_third_place', $third)->lockForUpdate());
                    if ($next === null) {
                        continue;
                    }
                    if ($next['game_id'] !== null || $next['winner_id'] !== null) {
                        throw new \DomainException('Le match suivant (' . self::roundName($targetRound, $rounds, $third) . ') a déjà commencé : corrigez-le d\'abord.');
                    }
                    BracketMatch::query()->whereKey($next['id'])->update(["player{$slot}_id" => null, "seed{$slot}" => null]);
                }
            }
            BracketMatch::query()->whereKey($match['id'])->update(['winner_id' => null, 'decided_by' => null]);
        });
    }

    /**
     * Prévient les deux joueurs du résultat, et ceux des matchs suivants désormais complets.
     *
     * @param array<string, mixed> $match
     */
    private static function notifyResult(int $competitionId, array $match, int $winnerId): void
    {
        $rounds = self::roundCount((int) (self::settings($competitionId)['size'] ?? 2));
        $round = (int) $match['round'];
        $third = (bool) $match['is_third_place'];
        $loserId = $winnerId === (int) $match['player1_id'] ? (int) $match['player2_id'] : (int) $match['player1_id'];
        $nextName = !$third && $round < $rounds ? self::roundName($round + 1, $rounds) : null;
        GameEvents::bracketResult($competitionId, $winnerId, $loserId, self::roundName($round, $rounds, $third), $nextName);

        if ($nextName === null) {
            return;
        }
        $positions = [[$round + 1, intdiv((int) $match['position'], 2), false]];
        if ($round === $rounds - 1) {
            $positions[] = [$rounds, 1, true];
        }
        foreach ($positions as [$targetRound, $position, $isThird]) {
            $next = Model::row(BracketMatch::query()->where('competition_id', $competitionId)
                ->where('round', $targetRound)->where('position', $position)->where('is_third_place', $isThird));
            if ($next !== null && $next['player1_id'] !== null && $next['player2_id'] !== null && $next['winner_id'] === null && $next['game_id'] === null) {
                GameEvents::bracketMatchReady($next, self::roundName($targetRound, $rounds, $isThird));
            }
        }
    }

    /** Nom d'un joueur (journal d'activité). */
    public static function playerName(int $playerId): string
    {
        return (string) (Player::query()->whereKey($playerId)->value('name') ?? '');
    }
}
