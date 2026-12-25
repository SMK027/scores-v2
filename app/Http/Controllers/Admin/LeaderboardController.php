<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Models\LeaderboardConfig;
use App\Models\ActivityLog;

/**
 * Administration — Critères du classement global.
 */
class LeaderboardController extends AdminController
{
    /**
     * Affiche la configuration des criteres du leaderboard global.
     */
    public function leaderboardCriteria()
    {
        $this->checkAdminOrSuperAdmin();

        $model = new LeaderboardConfig();
        $config = $model->getConfig();

        return $this->render('admin/leaderboard_criteria', [
            'title'      => 'Critères du leaderboard',
            'activeMenu' => 'admin',
            'config'     => $config,
        ]);
    }

    /**
     * Met a jour les criteres du leaderboard global.
     */
    public function updateLeaderboardCriteria()
    {
        $this->checkAdminOrSuperAdmin();

        $model = new LeaderboardConfig();

        $minRounds = max(1, (int) ($this->request()->post()['min_rounds_played'] ?? 5));
        $minSpaces = max(1, (int) ($this->request()->post()['min_spaces_played'] ?? 2));

        $updates = [
            'min_rounds_played' => (string) $minRounds,
            'min_spaces_played' => (string) $minSpaces,
        ];

        $model->updateAll($updates);

        ActivityLog::logAdmin('leaderboard_criteria.update', $this->getCurrentUserId(), null, null, $updates);

        $this->setFlash('success', 'Critères du leaderboard mis à jour avec succès.');
        $this->redirect('/admin/leaderboard-criteria');
    }
}
