<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Competition;
use App\Models\Game;
use App\Models\GamePlayer;
use App\Models\Round;
use App\Models\RoundScore;
use App\Models\Season;
use App\Models\Space;
use App\Services\Export;
use App\Services\GlobalLeaderboard;
use App\Services\SpaceStatistics;
use App\Support\SpaceAccess;

/**
 * Exports : partie (CSV, PDF), classement d'un espace ou d'une saison (CSV, PDF), leaderboard
 * global (CSV, PDF) et calendrier des compétitions (.ics).
 */
class ExportController extends Controller
{
    /** @return array<string, mixed> espace */
    private function space(string $id): array
    {
        $this->requireAuth();
        $space = (new Space())->findRow((int) $id);
        if (!$space || !SpaceAccess::checkSpaceAccess((int) $id, $this->getCurrentUserId())) {
            $this->setFlash('danger', 'Accès non autorisé.');
            $this->redirect('/spaces');
        }

        return $space;
    }

    /** Partie : scores manche par manche, totaux et classement final. */
    public function game(string $id, string $gid, string $format)
    {
        $space = $this->space($id);
        $game = (new Game())->findWithDetails((int) $gid);
        if (!$game || (int) $game['space_id'] !== (int) $id) {
            $this->setFlash('danger', 'Partie introuvable.');
            $this->redirect("/spaces/{$id}/games");
        }

        $players = (new GamePlayer())->findByGame((int) $gid);
        $rounds = (new Round())->findByGame((int) $gid);
        $scores = (new RoundScore())->findByGame((int) $gid);
        $date = $game['started_at'] ?? $game['created_at'];
        $filename = $game['game_type_name'] . ' ' . date('Y-m-d', strtotime((string) $date)) . ' ' . $gid;

        if ($format === 'csv') {
            $rows = [];
            foreach ($rounds as $round) {
                $line = ['Manche ' . $round['round_number']];
                foreach ($players as $player) {
                    $score = $scores[$round['id']][$player['player_id']]['score'] ?? null;
                    $line[] = $score !== null ? (float) $score : null;
                }
                $rows[] = $line;
            }
            $rows[] = array_merge(['Total'], array_map(static fn (array $p): float => (float) $p['total_score'], $players));
            $rows[] = array_merge(['Rang'], array_map(static fn (array $p): ?int => $p['rank'] !== null ? (int) $p['rank'] : null, $players));

            return Export::csv($filename, array_merge([''], array_column($players, 'player_name')), $rows);
        }

        return Export::pdf('exports.game', [
            'space'   => $space,
            'game'    => $game,
            'players' => $players,
            'rounds'  => $rounds,
            'scores'  => $scores,
        ], $filename, count($players) > 6);
    }

    /** Classement d'un espace (toute la période, ou une saison avec ?season=). */
    public function ranking(string $id, string $format)
    {
        $space = $this->space($id);
        $range = Season::resolve((int) $id, $this->request()->query('season'));
        $stats = new SpaceStatistics();
        $rows = $stats->topPlayers($stats->roundPerformance((int) $id, $range['from_day'], $range['to_day']), PHP_INT_MAX);

        // Ex-aequo : même nombre de manches gagnées et même taux.
        $rank = 0;
        $previous = null;
        foreach ($rows as $i => &$row) {
            $key = [$row['rounds_won'], $row['win_rate']];
            if ($key !== $previous) {
                $rank = $i + 1;
            }
            $previous = $key;
            $row['rank'] = $rank;
        }
        unset($row);

        $season = $range['season'];
        $title = 'Classement — ' . $space['name'] . ($season ? ' — ' . $season['name'] : '');

        if ($format === 'csv') {
            return Export::csv($title, ['Rang', 'Joueur', 'Manches jouées', 'Manches gagnées', 'Taux de victoire (%)'],
                array_map(static fn (array $r): array => [$r['rank'], $r['name'], $r['rounds_played'], $r['rounds_won'], (float) $r['win_rate']], $rows));
        }

        return Export::pdf('exports.ranking', [
            'title'    => $title,
            'subtitle' => $season
                ? 'Saison du ' . date('d/m/Y', strtotime((string) $season['starts_on'])) . ' au ' . date('d/m/Y', strtotime((string) $season['ends_on']))
                : 'Toutes les parties de l\'espace',
            'nameLabel' => 'Joueur',
            'rows'     => array_map(static fn (array $r): array => ['rank' => $r['rank'], 'name' => $r['name'], 'played' => $r['rounds_played'], 'won' => $r['rounds_won'], 'rate' => (float) $r['win_rate']], $rows),
        ], $title);
    }

    /** Leaderboard global, mêmes filtres de période que la page. */
    public function leaderboard(GlobalLeaderboard $leaderboard, string $format)
    {
        $this->requireAuth();
        $query = $this->request()->query();
        $range = $leaderboard->resolvePeriod((string) ($query['period'] ?? 'all'), (string) ($query['from'] ?? ''), (string) ($query['to'] ?? ''));
        $rows = $leaderboard->cachedRows($range);

        $lastRate = null;
        $rank = 0;
        foreach ($rows as $i => &$row) {
            if ($lastRate === null || (float) $row['win_rate'] !== $lastRate) {
                $rank = $i + 1;
            }
            $lastRate = (float) $row['win_rate'];
            $row['display_rank'] = $rank;
        }
        unset($row);

        $periods = ['all' => 'Toutes périodes', '7d' => '7 derniers jours', '30d' => '30 derniers jours', '3m' => '3 derniers mois',
            '6m' => '6 derniers mois', '1y' => 'Dernière année'];
        $subtitle = $range['period'] === 'custom'
            ? 'Du ' . ($range['custom_from'] ?: '…') . ' au ' . ($range['custom_to'] ?: '…')
            : ($periods[$range['period']] ?? $range['period']);
        $title = 'Leaderboard global';

        if ($format === 'csv') {
            return Export::csv($title . ' ' . $range['period'], ['Rang', 'Utilisateur', 'Manches jouées', 'Manches gagnées', 'Taux de victoire (%)'],
                array_map(static fn (array $r): array => [$r['display_rank'], $r['username'], $r['rounds_played'], $r['rounds_won'], (float) $r['win_rate']], $rows));
        }

        return Export::pdf('exports.ranking', [
            'title'     => $title,
            'subtitle'  => $subtitle,
            'nameLabel' => 'Utilisateur',
            'rows'      => array_map(static fn (array $r): array => ['rank' => $r['display_rank'], 'name' => $r['username'], 'played' => $r['rounds_played'], 'won' => $r['rounds_won'], 'rate' => (float) $r['win_rate']], $rows),
        ], $title . ' ' . $range['period']);
    }

    /** Calendrier des compétitions d'un espace. */
    public function competitionsCalendar(string $id)
    {
        $space = $this->space($id);
        $competitions = (new Competition())->findBySpace((int) $id);

        return Export::ics('Compétitions ' . $space['name'], 'Compétitions — ' . $space['name'],
            array_map(fn (array $c): array => $this->event($c), $competitions));
    }

    /** Une compétition (bouton « Ajouter à mon agenda »). */
    public function competitionCalendar(string $id, string $cid)
    {
        $this->space($id);
        $competition = (new Competition())->findRow((int) $cid);
        if (!$competition || (int) $competition['space_id'] !== (int) $id) {
            $this->setFlash('danger', 'Compétition introuvable.');
            $this->redirect("/spaces/{$id}/competitions");
        }

        return Export::ics((string) $competition['name'], (string) $competition['name'], [$this->event($competition)]);
    }

    /**
     * @param  array<string, mixed>  $competition
     * @return array{uid: string, start: string, end: string, summary: string, description: string, url: string, status: string}
     */
    private function event(array $competition): array
    {
        $base = rtrim((string) config('app.url'), '/');
        $host = (string) (parse_url($base, PHP_URL_HOST) ?: 'scores');

        return [
            'uid'         => 'competition-' . (int) $competition['id'] . '@' . $host,
            'start'       => (string) $competition['starts_at'],
            'end'         => (string) $competition['ends_at'],
            'summary'     => '🏆 ' . $competition['name'],
            'description' => trim((string) ($competition['description'] ?? '')),
            'url'         => $base . '/spaces/' . (int) $competition['space_id'] . '/competitions/' . (int) $competition['id'],
            'status'      => $competition['status'] === 'planned' ? 'TENTATIVE' : 'CONFIRMED',
        ];
    }
}
