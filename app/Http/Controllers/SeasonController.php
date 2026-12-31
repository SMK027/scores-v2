<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Season;
use App\Models\Space;
use App\Services\SpaceStatistics;
use App\Services\StatsCache;
use App\Support\SpaceAccess;

/**
 * Saisons d'un espace : liste (en cours, à venir, archivées avec leur podium), classement
 * d'une saison, création / modification / suppression par les gestionnaires.
 */
class SeasonController extends Controller
{
    private const MANAGERS = ['admin', 'manager'];

    /** @return array{space: array<string, mixed>, member: array<string, mixed>} */
    private function context(string $spaceId, array $roles = ['admin', 'manager', 'member', 'guest']): array
    {
        $this->requireAuth();
        $space = (new Space())->findRow((int) $spaceId);
        $member = $space ? SpaceAccess::checkSpaceAccess((int) $spaceId, $this->getCurrentUserId(), $roles) : null;
        if (!$member) {
            $this->setFlash('danger', 'Accès non autorisé.');
            // Membre sans le rôle requis : retour aux saisons ; sinon, liste des espaces.
            $isMember = $space && SpaceAccess::checkSpaceAccess((int) $spaceId, $this->getCurrentUserId());
            $this->redirect($isMember ? '/spaces/' . (int) $spaceId . '/seasons' : '/spaces');
        }

        return ['space' => $space, 'member' => $member];
    }

    /**
     * Classement d'une saison (manches gagnées, puis taux), mis en cache avec les statistiques.
     *
     * @return list<array{id: int, name: string, rounds_played: int, rounds_won: int, win_rate: float}>
     */
    public static function standings(int $spaceId, array $season): array
    {
        $key = 'season-standings:' . (int) $season['id'] . ':' . $season['starts_on'] . ':' . $season['ends_on'];

        return StatsCache::remember($key, function () use ($spaceId, $season): array {
            $stats = new SpaceStatistics();
            $performance = $stats->roundPerformance($spaceId, (string) $season['starts_on'], (string) $season['ends_on']);

            return $stats->topPlayers($performance, PHP_INT_MAX);
        });
    }

    public function index(string $id)
    {
        $ctx = $this->context($id);
        $seasons = (new Season())->findBySpace((int) $id);
        foreach ($seasons as &$season) {
            $season['podium'] = $season['state'] === 'upcoming' ? [] : array_slice(self::standings((int) $id, $season), 0, 3);
        }
        unset($season);

        return $this->render('seasons/index', [
            'title'        => 'Saisons',
            'currentSpace' => $ctx['space'],
            'spaceRole'    => $ctx['member']['role'],
            'activeMenu'   => 'stats',
            'seasons'      => $seasons,
            'canManage'    => in_array($ctx['member']['role'], self::MANAGERS, true),
        ]);
    }

    public function show(string $id, string $sid)
    {
        $ctx = $this->context($id);
        $season = (new Season())->findInSpace((int) $id, (int) $sid);
        if ($season === null) {
            $this->setFlash('danger', 'Saison introuvable.');
            $this->redirect('/spaces/' . (int) $id . '/seasons');
        }

        return $this->render('seasons/show', [
            'title'        => 'Saison ' . $season['name'],
            'currentSpace' => $ctx['space'],
            'spaceRole'    => $ctx['member']['role'],
            'activeMenu'   => 'stats',
            'season'       => $season,
            'standings'    => self::standings((int) $id, $season),
            'canManage'    => in_array($ctx['member']['role'], self::MANAGERS, true),
        ]);
    }

    public function editForm(string $id, ?string $sid = null)
    {
        $ctx = $this->context($id, self::MANAGERS);
        $season = $sid !== null ? (new Season())->findInSpace((int) $id, (int) $sid) : null;
        if ($sid !== null && $season === null) {
            $this->setFlash('danger', 'Saison introuvable.');
            $this->redirect('/spaces/' . (int) $id . '/seasons');
        }

        return $this->render('seasons/form', [
            'title'        => $season ? 'Modifier la saison' : 'Nouvelle saison',
            'currentSpace' => $ctx['space'],
            'spaceRole'    => $ctx['member']['role'],
            'activeMenu'   => 'stats',
            'season'       => $season,
        ]);
    }

    public function store(string $id)
    {
        $this->save($id, null);
    }

    public function update(string $id, string $sid)
    {
        $this->save($id, (int) $sid);
    }

    private function save(string $id, ?int $seasonId): never
    {
        $this->context($id, self::MANAGERS);
        $spaceId = (int) $id;
        $model = new Season();
        $back = '/spaces/' . $spaceId . '/seasons/' . ($seasonId !== null ? $seasonId . '/edit' : 'create');

        if ($seasonId !== null && $model->findInSpace($spaceId, $seasonId) === null) {
            $this->setFlash('danger', 'Saison introuvable.');
            $this->redirect('/spaces/' . $spaceId . '/seasons');
        }

        $post = $this->request()->post();
        $name = trim((string) ($post['name'] ?? ''));
        $startsOn = (string) ($post['starts_on'] ?? '');
        $endsOn = (string) ($post['ends_on'] ?? '');
        $valid = static fn (string $d): bool => preg_match('/^\d{4}-\d{2}-\d{2}$/', $d) === 1 && checkdate((int) substr($d, 5, 2), (int) substr($d, 8, 2), (int) substr($d, 0, 4));

        $error = match (true) {
            $name === '' || mb_strlen($name) > 100 => 'Le nom est obligatoire (100 caractères au plus).',
            !$valid($startsOn) || !$valid($endsOn) => 'Les dates de début et de fin sont obligatoires.',
            $endsOn < $startsOn                     => 'La fin doit être le même jour que le début ou après.',
            default                                 => null,
        };
        if ($error === null && ($overlap = $model->overlaps($spaceId, $startsOn, $endsOn, $seasonId)) !== null) {
            $error = 'Ces dates recouvrent la saison « ' . $overlap['name'] . ' ».';
        }
        if ($error !== null) {
            $this->request()->session()->flashInput(['name' => $name, 'starts_on' => $startsOn, 'ends_on' => $endsOn]);
            $this->setFlash('danger', $error);
            $this->redirect($back);
        }

        $data = ['name' => $name, 'starts_on' => $startsOn, 'ends_on' => $endsOn];
        if ($seasonId === null) {
            $seasonId = $model->insertRow($data + ['space_id' => $spaceId, 'created_by' => $this->getCurrentUserId()]);
            ActivityLog::logSpace($spaceId, 'season.create', $this->getCurrentUserId(), 'season', $seasonId, $data);
            $this->setFlash('success', 'Saison créée.');
        } else {
            $model->updateRow($seasonId, $data);
            ActivityLog::logSpace($spaceId, 'season.update', $this->getCurrentUserId(), 'season', $seasonId, $data);
            $this->setFlash('success', 'Saison modifiée.');
        }
        $this->redirect('/spaces/' . $spaceId . '/seasons/' . $seasonId);
    }

    public function delete(string $id, string $sid)
    {
        $this->context($id, self::MANAGERS);
        $model = new Season();
        $season = $model->findInSpace((int) $id, (int) $sid);
        if ($season !== null) {
            $model->deleteRow((int) $sid);
            ActivityLog::logSpace((int) $id, 'season.delete', $this->getCurrentUserId(), 'season', (int) $sid, ['name' => $season['name']]);
            $this->setFlash('success', 'Saison supprimée (les parties ne sont pas touchées).');
        }
        $this->redirect('/spaces/' . (int) $id . '/seasons');
    }
}
