<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\ActivityLog;
use App\Models\Competition;
use App\Services\CompetitionScreen;
use Illuminate\Support\Facades\Gate;

/**
 * Écran géant d'une compétition : lien secret (création, régénération, désactivation par les
 * organisateurs de compétitions) et page publique en lecture seule.
 */
class CompetitionScreenController extends Controller
{
    private function competitionForStaff(string $id, string $cid): array
    {
        $this->requireAuth();
        // Même règle que la gestion des compétitions (CompetitionController::requireStaff).
        if (Gate::denies('competition.organize')) {
            $this->setFlash('danger', 'Vous n\'avez pas les permissions nécessaires.');
            $this->redirect("/spaces/{$id}/competitions/{$cid}");
        }
        $competition = (new Competition())->findRow((int) $cid);
        if (!$competition || (int) $competition['space_id'] !== (int) $id) {
            $this->setFlash('danger', 'Compétition introuvable.');
            $this->redirect("/spaces/{$id}/competitions");
        }

        return $competition;
    }

    /** Crée ou régénère le lien (l'ancien cesse de fonctionner). */
    public function generate(string $id, string $cid)
    {
        $competition = $this->competitionForStaff($id, $cid);
        $regenerate = !empty($competition['screen_token']);
        (new Competition())->updateRow((int) $cid, ['screen_token' => CompetitionScreen::newToken()]);
        ActivityLog::logCompetition((int) $cid, $regenerate ? 'competition.screen_regenerated' : 'competition.screen_enabled', $this->getCurrentUserId(), 'competition', (int) $cid);
        $this->setFlash('success', $regenerate ? 'Nouveau lien d\'écran géant créé : l\'ancien ne fonctionne plus.' : 'Lien d\'écran géant créé.');
        $this->redirect("/spaces/{$id}/competitions/{$cid}#ecran-geant");
    }

    public function revoke(string $id, string $cid)
    {
        $this->competitionForStaff($id, $cid);
        (new Competition())->updateRow((int) $cid, ['screen_token' => null]);
        ActivityLog::logCompetition((int) $cid, 'competition.screen_disabled', $this->getCurrentUserId(), 'competition', (int) $cid);
        $this->setFlash('success', 'Écran géant désactivé.');
        $this->redirect("/spaces/{$id}/competitions/{$cid}#ecran-geant");
    }

    /** Page publique (projecteur, télévision) : aucun compte requis. */
    public function show(string $token)
    {
        $competition = CompetitionScreen::findByToken($token);
        if ($competition === null) {
            abort(404);
        }

        return response()->view('competitions/screen', [
            'token'   => $token,
            'initial' => (new CompetitionScreen())->data($competition),
        ])->header('X-Robots-Tag', 'noindex, nofollow')->header('Referrer-Policy', 'no-referrer');
    }

    public function data(string $token)
    {
        $competition = CompetitionScreen::findByToken($token);
        if ($competition === null) {
            return response()->json(['success' => false, 'message' => 'Lien invalide ou désactivé.'], 404);
        }

        return response()->json(['success' => true] + (new CompetitionScreen())->data($competition))->header('Cache-Control', 'no-store');
    }
}
