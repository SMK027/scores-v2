<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\User;
use App\Support\Features;
use Illuminate\Support\Facades\Auth;

/**
 * Lien signé d'export créé par l'API mobile (ExportApiController::link) : l'utilisateur du lien
 * devient celui de la requête, sans ouvrir de session, puis ExportController fait ses contrôles.
 */
class ExportLinkController extends Controller
{
    public function download()
    {
        $query = $this->request()->query();
        $user = User::find((int) ($query['user'] ?? 0));
        if (!$user || ($user->account_status ?? User::ACCOUNT_STATUS_ACTIVE) !== User::ACCOUNT_STATUS_ACTIVE || !empty($user->is_anonymized)) {
            abort(403);
        }
        Auth::setUser($user);

        $kind = (string) ($query['kind'] ?? '');
        if (str_ends_with($kind, '_ics') && !Features::enabled('competitions')) {
            abort(403);
        }
        $space = (string) (int) ($query['space'] ?? 0);
        $format = (string) ($query['format'] ?? '');
        $exports = app(ExportController::class);

        return match ($kind) {
            'game'             => app()->call([$exports, 'game'], ['id' => $space, 'gid' => (string) (int) ($query['game'] ?? 0), 'format' => $format]),
            'ranking'          => app()->call([$exports, 'ranking'], ['id' => $space, 'format' => $format]),
            'leaderboard'      => app()->call([$exports, 'leaderboard'], ['format' => $format]),
            'competitions_ics' => app()->call([$exports, 'competitionsCalendar'], ['id' => $space]),
            'competition_ics'  => app()->call([$exports, 'competitionCalendar'], ['id' => $space, 'cid' => (string) (int) ($query['competition'] ?? 0)]),
            default            => abort(404),
        };
    }
}
