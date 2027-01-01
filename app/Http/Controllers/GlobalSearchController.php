<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\GlobalSearch;
use App\Support\SpaceAccess;

/**
 * Recherche globale (palette Ctrl+K) : données de tous les espaces dont
 * l'utilisateur est membre, et comptes utilisateurs pour le personnel global.
 *
 * GET /search/global?q=… → { query, groups: [{ key, label, items: [{ label, hint, url }] }] }
 * Les pages et actions du site sont proposées côté navigateur (partials/command_palette).
 */
class GlobalSearchController extends Controller
{
    public function search()
    {
        $this->requireAuth();
        $q = (string) ($this->request()->query()['q'] ?? '');

        $this->json((new GlobalSearch())->search((int) $this->getCurrentUserId(), $q, SpaceAccess::isGlobalStaff()));
    }
}
