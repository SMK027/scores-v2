<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Models\ActivityLog;
use App\Models\Model;
use App\Monitoring\HealthCheck;
use Illuminate\Support\Facades\DB;

/**
 * Administration — Supervision : santé des services, erreurs serveur regroupées, requêtes lentes.
 */
class MonitoringController extends AdminController
{
    private const PER_PAGE = 30;

    public function index()
    {
        $this->checkAdminOrSuperAdmin();

        $tab = in_array($this->request()->query('tab'), ['errors', 'resolved', 'slow'], true) ? $this->request()->query('tab') : 'errors';
        $page = max(1, (int) $this->request()->query('page', 1));

        if ($tab === 'slow') {
            $query = DB::table('slow_queries')->orderByDesc('max_ms');
        } else {
            $query = DB::table('error_reports')
                ->when($tab === 'errors', fn ($q) => $q->whereNull('resolved_at'))
                ->when($tab === 'resolved', fn ($q) => $q->whereNotNull('resolved_at'))
                ->orderByDesc('last_seen_at');
        }
        $result = Model::paginateRows($query, $page, self::PER_PAGE);

        return $this->render('admin/monitoring', [
            'title'      => 'Supervision',
            'activeMenu' => 'admin',
            'health'     => HealthCheck::run(),
            'tab'        => $tab,
            'rows'       => $result['data'],
            'pagination' => $result,
            'counts'     => [
                'errors'   => DB::table('error_reports')->whereNull('resolved_at')->count(),
                'resolved' => DB::table('error_reports')->whereNotNull('resolved_at')->count(),
                'slow'     => DB::table('slow_queries')->count(),
            ],
            'slowThreshold' => (int) config('scores.monitoring.slow_query_ms'),
        ]);
    }

    public function showError(string $id)
    {
        $this->checkAdminOrSuperAdmin();

        $error = Model::row(DB::table('error_reports')->where('id', (int) $id));
        if ($error === null) {
            $this->setFlash('danger', 'Erreur introuvable.');
            $this->redirect('/admin/monitoring');
        }

        return $this->render('admin/monitoring_error', [
            'title'      => 'Erreur serveur',
            'activeMenu' => 'admin',
            'error'      => $error,
        ]);
    }

    public function resolveError(string $id)
    {
        $this->checkAdminOrSuperAdmin();

        DB::table('error_reports')->where('id', (int) $id)->update(['resolved_at' => now()]);
        ActivityLog::logAdmin('monitoring.error_resolved', $this->getCurrentUserId(), null, null, ['error_id' => (int) $id]);
        $this->setFlash('success', 'Erreur marquée comme résolue. Elle sera rouverte si elle se reproduit.');
        $this->redirect('/admin/monitoring');
    }

    public function resolveAll()
    {
        $this->checkAdminOrSuperAdmin();

        $count = DB::table('error_reports')->whereNull('resolved_at')->update(['resolved_at' => now()]);
        ActivityLog::logAdmin('monitoring.errors_resolved_all', $this->getCurrentUserId(), null, null, ['count' => $count]);
        $this->setFlash('success', "{$count} erreur(s) marquée(s) comme résolue(s).");
        $this->redirect('/admin/monitoring');
    }

    public function clearSlowQueries()
    {
        $this->checkAdminOrSuperAdmin();

        DB::table('slow_queries')->delete();
        ActivityLog::logAdmin('monitoring.slow_queries_cleared', $this->getCurrentUserId());
        $this->setFlash('success', 'Liste des requêtes lentes vidée.');
        $this->redirect('/admin/monitoring?tab=slow');
    }
}
