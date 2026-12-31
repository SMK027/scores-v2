<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Models\Announcement;
use App\Support\Features;
use App\Support\Maintenance;
use App\Support\RequestUser;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * État global du site pour l'application mobile : maintenance, annonces et fonctionnalités actives.
 * Public et toujours accessible (même en maintenance) ; un JWT facultatif fait reconnaître le staff
 * et les annonces réservées aux connectés. Interrogé régulièrement : non journalisé dans activity_logs.
 */
class SiteApiController
{
    /**
     * GET /api/site-status
     */
    public function status(Request $request): JsonResponse
    {
        $user = RequestUser::resolve($request);

        return response()->json([
            'success'       => true,
            'is_staff'      => RequestUser::isGlobalStaff($request),
            'maintenance'   => Maintenance::state(),
            'announcements' => array_map([Announcement::class, 'toApi'], Announcement::visibleFor($user)),
            'features'      => Features::publicStates(),
        ], 200, ['Cache-Control' => 'no-store'], JSON_UNESCAPED_UNICODE);
    }
}
