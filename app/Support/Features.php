<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Fonctionnalités du site activables/désactivables par l'administration (page /admin/features).
 *
 * Toutes sont actives par défaut. Une fonctionnalité désactivée est refusée par le middleware
 * « feature » (pages web, API) et masquée dans les vues ; le staff global garde l'accès,
 * comme pour les restrictions d'espace, afin de pouvoir vérifier ou dépanner.
 */
final class Features
{
    /** @var array<string, array{label: string, description: string}> */
    public const ALL = [
        'registration' => [
            'label'       => 'Inscription',
            'description' => 'Création de nouveaux comptes (site et application mobile).',
        ],
        'space_creation' => [
            'label'       => 'Création d\'espaces',
            'description' => 'Création de nouveaux espaces par les utilisateurs.',
        ],
        'interactive_games' => [
            'label'       => 'Jeux interactifs',
            'description' => 'Rubrique « Jouer en ligne » (morpion, yams…) et parties en cours.',
        ],
        'lobbies' => [
            'label'       => 'Salons multijoueurs',
            'description' => 'Salons de jeu, invitations et lancement de parties à plusieurs.',
        ],
        'competitions' => [
            'label'       => 'Compétitions',
            'description' => 'Compétitions des espaces, sessions et interfaces d\'arbitrage.',
        ],
        'member_cards' => [
            'label'       => 'Cartes de membre',
            'description' => 'Génération des cartes et vérification publique (/cards).',
        ],
        'contact' => [
            'label'       => 'Tickets de contact',
            'description' => 'Création et réponse aux tickets par les espaces (la modération garde l\'accès).',
        ],
        'comments' => [
            'label'       => 'Commentaires',
            'description' => 'Ajout de commentaires sur les parties (la suppression reste possible).',
        ],
        'space_transfer' => [
            'label'       => 'Import / export d\'espace',
            'description' => 'Export et import de la configuration d\'un espace.',
        ],
        'avatar_upload' => [
            'label'       => 'Photos de profil',
            'description' => 'Envoi de nouvelles photos de profil (la suppression reste possible).',
        ],
    ];

    public static function exists(string $key): bool
    {
        return isset(self::ALL[$key]);
    }

    /**
     * Fonctionnalité active pour tout le monde (sans tenir compte du contournement staff).
     */
    public static function globallyEnabled(string $key): bool
    {
        return SiteSettings::instance()->bool('feature.' . $key, true);
    }

    /**
     * Fonctionnalité utilisable par l'utilisateur courant (staff global : toujours).
     */
    public static function enabled(string $key): bool
    {
        if (self::globallyEnabled($key)) {
            return true;
        }

        return RequestUser::isGlobalStaff(request());
    }

    /**
     * Message affiché quand la fonctionnalité est désactivée.
     */
    public static function disabledMessage(string $key): string
    {
        $label = self::ALL[$key]['label'] ?? $key;
        $message = 'La fonctionnalité « ' . $label . ' » est temporairement désactivée par l\'administration du site.';
        $reason = trim((string) SiteSettings::instance()->get('feature.' . $key . '.message'));

        return $reason !== '' ? $message . ' ' . $reason : $message;
    }

    /**
     * État de chaque fonctionnalité pour le public (API mobile).
     *
     * @return array<string, bool>
     */
    public static function publicStates(): array
    {
        $states = [];
        foreach (array_keys(self::ALL) as $key) {
            $states[$key] = self::enabled($key);
        }

        return $states;
    }
}
