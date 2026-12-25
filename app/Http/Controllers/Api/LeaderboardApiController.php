<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Services\GlobalLeaderboard;

/**
 * API REST mobile du leaderboard global.
 */
class LeaderboardApiController extends ApiController
{
    /**
     * GET /api/leaderboard?period=all|7d|30d|3m|6m|1y|custom&from=YYYY-MM-DD&to=YYYY-MM-DD
     */
    public function index(GlobalLeaderboard $leaderboard)
    {
        $this->requireAuth();

        $query = $this->request()->query();
        $range = $leaderboard->resolvePeriod((string) ($query['period'] ?? 'all'), (string) ($query['from'] ?? ''), (string) ($query['to'] ?? ''));
        $rows = $leaderboard->rows($range['date_from'], $range['date_to']);

        $this->json([
            'success'     => true,
            'period'      => $range['period'],
            'custom_from' => $range['custom_from'],
            'custom_to'   => $range['custom_to'],
            'criteria'    => $leaderboard->criteria(),
            'leaderboard' => $rows,
            'total'       => count($rows),
        ]);
    }
}
