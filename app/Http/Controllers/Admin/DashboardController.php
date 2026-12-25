<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Models\User;
use App\Models\Space;
use App\Models\Player;
use App\Models\ContactTicket;
use App\Models\Game;
use App\Models\ActivityLog;

/**
 * Administration — Tableau de bord et journal d'activité de l'administration.
 */
class DashboardController extends AdminController
{
    /**
     * Tableau de bord admin.
     */
    public function dashboard()
    {
        $this->checkAdmin();

        // Stats globales
        $stats = [
            'total_users'   => User::query()->count(),
            'total_spaces'  => Space::query()->count(),
            'total_games'   => Game::query()->count(),
            'total_players' => Player::query()->count(),
        ];

        // Derniers inscrits
        $recentUsers = User::rows(User::query()
            ->select('id', 'username', 'email', 'global_role', 'created_at')
            ->orderByDesc('created_at')
            ->limit(10));

        // Derniers espaces
        $recentSpaces = Space::rows(Space::query()
            ->from('spaces as s')
            ->join('users as u', 'u.id', '=', 's.created_by')
            ->select('s.id', 's.name', 's.created_at', 'u.username as owner_name')
            ->orderByDesc('s.created_at')
            ->limit(10));

        $role = current_global_role();
        $canAdminOnly = in_array($role, ['admin', 'superadmin'], true);

        // Tickets non résolus (open + in_progress)
        $openTicketsCount = ContactTicket::query()->whereIn('status', ['open', 'in_progress'])->count();

        return $this->render('admin/dashboard', [
            'title'           => 'Administration',
            'activeMenu'      => 'admin',
            'stats'           => $stats,
            'recentUsers'     => $recentUsers,
            'recentSpaces'    => $recentSpaces,
            'canAdminOnly'    => $canAdminOnly,
            'openTicketsCount' => $openTicketsCount,
        ]);
    }

    /**
     * Affiche le journal d'activité global.
     */
    public function activityLogs()
    {
        $this->checkAdminOrSuperAdmin();

        $page = max(1, (int) ($this->request()->query()['page'] ?? 1));
        $filters = [
            'scope'  => $this->request()->query()['scope'] ?? '',
            'action' => $this->request()->query()['action'] ?? '',
            'user'   => $this->request()->query()['user'] ?? '',
        ];

        $logModel = new ActivityLog();
        $result = $logModel->search($filters, $page, 50);

        return $this->render('admin/activity_logs', [
            'title'      => 'Journal d\'activité',
            'activeMenu' => 'admin',
            'logs'       => $result['data'],
            'pagination' => $result,
            'filters'    => $filters,
        ]);
    }
}
