<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\GlobalLeaderboard;

/**
 * Classement global des utilisateurs par taux de victoire.
 */
class LeaderboardController extends Controller
{
    public function index(GlobalLeaderboard $leaderboard)
    {
        $this->requireAuth();

        $query = $this->request()->query();
        $range = $leaderboard->resolvePeriod((string) ($query['period'] ?? 'all'), (string) ($query['from'] ?? ''), (string) ($query['to'] ?? ''));

        // Rangs calculés sur la liste complète (ex-aequo compris), puis pagination :
        // afficher des milliers de lignes d'un coup produisait des pages de plusieurs Mo.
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
        $perPage = 50;
        $lastPage = max(1, (int) ceil(count($rows) / $perPage));
        $page = min($lastPage, max(1, (int) ($query['page'] ?? 1)));

        return $this->render('leaderboard/index', [
            'title'       => 'Leaderboard global',
            'leaderboard' => array_slice($rows, ($page - 1) * $perPage, $perPage),
            'pagination'  => ['page' => $page, 'lastPage' => $lastPage, 'total' => count($rows)],
            'paginationQuery' => array_diff_key($query, ['page' => true]),
            'criteria'    => $leaderboard->criteria(),
            'period'      => $range['period'],
            'customFrom'  => $range['custom_from'],
            'customTo'    => $range['custom_to'],
        ]);
    }
}
