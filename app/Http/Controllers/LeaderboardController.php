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

        return $this->render('leaderboard/index', [
            'title'       => 'Leaderboard global',
            'leaderboard' => $leaderboard->rows($range['date_from'], $range['date_to']),
            'criteria'    => $leaderboard->criteria(),
            'period'      => $range['period'],
            'customFrom'  => $range['custom_from'],
            'customTo'    => $range['custom_to'],
        ]);
    }
}
