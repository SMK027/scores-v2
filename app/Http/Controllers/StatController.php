<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Space;
use App\Services\SpaceStatistics;
use App\Services\StatsCache;
use App\Support\SpaceAccess;

/**
 * Contrôleur des statistiques d'un espace.
 */
class StatController extends Controller
{
    /**
     * Affiche le tableau de bord statistiques de l'espace.
     */
    public function index(string $id, SpaceStatistics $statistics)
    {
        $this->requireAuth();
        $space = (new Space())->findRow((int) $id);
        if (!$space) {
            $this->setFlash('danger', 'Espace introuvable.');
            $this->redirect('/spaces');
        }
        $member = SpaceAccess::checkSpaceAccess((int) $id, $this->getCurrentUserId());
        if (!$member) {
            $this->setFlash('danger', 'Accès non autorisé.');
            $this->redirect('/spaces');
        }

        return $this->render('stats/index', [
            'title'        => 'Statistiques',
            'currentSpace' => $space,
            'spaceRole'    => $member['role'],
            'activeMenu'   => 'stats',
        ] + StatsCache::remember('space-dashboard:' . (int) $id, fn () => $statistics->dashboard((int) $id)));
    }
}
