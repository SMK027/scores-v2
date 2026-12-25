<?php

declare(strict_types=1);

namespace App\View\Composers;

use App\Models\Space;
use App\Models\SpaceInvitation;
use App\Models\User;
use App\Support\SpaceAccess;
use Illuminate\View\View;

/**
 * Données communes du layout principal, calculées une seule fois par requête.
 *
 * Les restrictions viennent de l'utilisateur déjà chargé par l'authentification et de l'espace
 * transmis par le contrôleur : aucune requête supplémentaire. Seul le compteur d'invitations
 * interroge la base, et il est mis en cache (voir SpaceInvitation::cachedPendingCountForUser).
 */
class LayoutComposer
{
    public function compose(View $view): void
    {
        // Mémorisé sur la requête : le layout peut être rendu plusieurs fois (pages d'erreur, inclusions).
        $attributes = request()->attributes;
        if (!$attributes->has('layout.user')) {
            $attributes->set('layout.user', $this->userData());
        }
        $view->with($attributes->get('layout.user'));

        $space = $view->getData()['currentSpace'] ?? null;
        $view->with('layoutSpaceRestrictions', is_array($space) ? self::spaceRestrictions($space) : []);
    }

    /**
     * @param array<string, mixed> $space
     * @return array<string, mixed>
     */
    private static function spaceRestrictions(array $space): array
    {
        if (array_key_exists('restrictions', $space)) {
            return self::decode($space['restrictions']);
        }

        // Ligne partielle transmise par un contrôleur : relecture de l'espace.
        return isset($space['id']) ? (new Space())->getRestrictions((int) $space['id']) : [];
    }

    /**
     * @return array<string, mixed>
     */
    private function userData(): array
    {
        $user = auth()->user();
        if (!$user instanceof User) {
            return [
                'layoutUserRestrictionLabels' => [],
                'layoutUserRestrictionReason' => null,
                'layoutPendingInvitations'    => 0,
                'layoutIsGlobalStaff'         => false,
            ];
        }

        $labels = [];
        foreach (self::decode($user->restrictions) as $key => $active) {
            if (!empty($active) && !empty(User::RESTRICTION_KEYS[$key])) {
                $labels[] = User::RESTRICTION_KEYS[$key];
            }
        }

        return [
            'layoutUserRestrictionLabels' => $labels,
            'layoutUserRestrictionReason' => $labels ? $user->restriction_reason : null,
            'layoutPendingInvitations'    => (new SpaceInvitation())->cachedPendingCountForUser((int) $user->id),
            'layoutIsGlobalStaff'         => SpaceAccess::isGlobalStaff(),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function decode(mixed $json): array
    {
        if (is_array($json)) {
            return $json;
        }
        if (!is_string($json) || $json === '') {
            return [];
        }
        $data = json_decode($json, true);

        return is_array($data) ? $data : [];
    }
}
