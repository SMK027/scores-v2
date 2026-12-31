<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Support\Features;
use App\Support\Maintenance;
use App\Support\RequestUser;

/**
 * État global du site pour l'application mobile : maintenance et fonctionnalités actives.
 * Public et toujours accessible (même en maintenance) ; un JWT facultatif fait reconnaître le staff.
 */
class SiteApiController extends ApiController
{
    /**
     * GET /api/site-status
     */
    public function status()
    {
        $request = $this->request();

        $this->json([
            'success'      => true,
            'is_staff'     => RequestUser::isGlobalStaff($request),
            'maintenance'  => Maintenance::state(),
            'features'     => Features::publicStates(),
        ]);
    }
}
