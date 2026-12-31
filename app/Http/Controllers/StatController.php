<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Season;
use App\Models\Space;
use App\Services\SpaceRecords;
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

        $range = Season::resolve((int) $id, $this->request()->query('season'));
        $cacheKey = 'space-dashboard:' . (int) $id . ':' . ($range['from_day'] ?? '') . ':' . ($range['to_day'] ?? '');

        return $this->render('stats/index', [
            'title'          => 'Statistiques',
            'currentSpace'   => $space,
            'spaceRole'      => $member['role'],
            'activeMenu'     => 'stats',
            'seasons'        => (new Season())->findBySpace((int) $id),
            'selectedSeason' => $range['season'],
        ] + StatsCache::remember($cacheKey, fn () => $statistics->dashboard((int) $id, $range['from_day'], $range['to_day'])));
    }

    /**
     * Records de l'espace (page dédiée : calcul coûteux sur les gros espaces, mis en cache 10 min).
     */
    public function records(string $id, SpaceRecords $records)
    {
        $this->requireAuth();
        $space = (new Space())->findRow((int) $id);
        $member = $space ? SpaceAccess::checkSpaceAccess((int) $id, $this->getCurrentUserId()) : null;
        if (!$member) {
            $this->setFlash('danger', 'Accès non autorisé.');
            $this->redirect('/spaces');
        }

        $range = Season::resolve((int) $id, $this->request()->query('season'));

        return $this->render('stats/records', [
            'title'          => 'Records',
            'currentSpace'   => $space,
            'spaceRole'      => $member['role'],
            'activeMenu'     => 'stats',
            'records'        => $records->cached((int) $id, $range['from'], $range['to']),
            'seasons'        => (new Season())->findBySpace((int) $id),
            'selectedSeason' => $range['season'],
        ]);
    }
}
