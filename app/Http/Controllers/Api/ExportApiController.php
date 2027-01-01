<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Support\Features;
use Illuminate\Support\Facades\URL;

/**
 * Exports depuis l'appli mobile : l'API vérifie l'accès puis renvoie un lien signé de courte
 * durée, que l'appli ouvre dans le navigateur (téléchargement CSV/PDF, agenda .ics).
 * Le lien est servi par ExportLinkController avec les mêmes contrôles que le site.
 */
class ExportApiController extends ApiController
{
    /** Durée de validité d'un lien (minutes). */
    public const TTL_MINUTES = 5;

    public const KINDS = ['game', 'ranking', 'leaderboard', 'competitions_ics', 'competition_ics'];

    /**
     * POST /api/exports/link
     * Body: { kind, format?, space_id?, game_id?, competition_id?, season?, period? }
     */
    public function link()
    {
        $this->requireAuth();
        $body = $this->getJsonBody();
        $kind = (string) ($body['kind'] ?? '');
        if (!in_array($kind, self::KINDS, true)) {
            $this->error('Export inconnu.');
        }

        $params = ['user' => $this->userId, 'kind' => $kind];
        if (in_array($kind, ['game', 'ranking', 'leaderboard'], true)) {
            $format = (string) ($body['format'] ?? '');
            if (!in_array($format, ['csv', 'pdf'], true)) {
                $this->error('Format invalide (csv ou pdf).');
            }
            $params['format'] = $format;
        }
        if (str_ends_with($kind, '_ics') && !Features::enabled('competitions')) {
            $this->error(Features::disabledMessage('competitions'), 403);
        }
        if ($kind !== 'leaderboard') {
            $params['space'] = (int) ($body['space_id'] ?? 0);
            $this->checkSpaceAccess($params['space']);
        }
        if ($kind === 'game') {
            $params['game'] = (int) ($body['game_id'] ?? 0);
        }
        if ($kind === 'competition_ics') {
            $params['competition'] = (int) ($body['competition_id'] ?? 0);
        }
        if ($kind === 'ranking' && is_numeric($body['season'] ?? null)) {
            $params['season'] = (int) $body['season'];
        }
        if ($kind === 'leaderboard') {
            $params['period'] = (string) ($body['period'] ?? 'all');
        }

        $this->json([
            'success'    => true,
            'url'        => URL::temporarySignedRoute('exports.signed', now()->addMinutes(self::TTL_MINUTES), $params),
            'expires_in' => self::TTL_MINUTES * 60,
        ]);
    }
}
