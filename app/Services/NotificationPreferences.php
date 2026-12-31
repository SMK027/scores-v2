<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * Préférences de notification : pour chaque catégorie d'événement, trois canaux (dans l'appli,
 * push mobile, email). Par défaut tout arrive dans l'appli ; push et email ne sont actifs que
 * pour les invitations. Seuls les écarts aux valeurs par défaut sont stockés.
 */
class NotificationPreferences
{
    public const CHANNELS = ['in_app' => 'Dans l\'appli', 'push' => 'Push mobile', 'email' => 'Email'];

    /**
     * Catégories proposées, types de notification couverts et canaux actifs par défaut.
     *
     * @var array<string, array{label: string, help: string, types: list<string>, defaults: array{in_app: bool, push: bool, email: bool}, staff?: bool}>
     */
    public const CATEGORIES = [
        'space_invite' => [
            'label'    => 'Invitations à rejoindre un espace',
            'help'     => 'Un membre vous invite dans son espace.',
            'types'    => ['space.invite'],
            'defaults' => ['in_app' => true, 'push' => true, 'email' => true],
        ],
        'lobby_invite' => [
            'label'    => 'Invitations à une partie en ligne',
            'help'     => 'Un joueur vous invite dans un salon de jeu.',
            'types'    => ['lobby.invite'],
            'defaults' => ['in_app' => true, 'push' => true, 'email' => true],
        ],
        'game_completed' => [
            'label'    => 'Fin de partie',
            'help'     => 'Une partie à laquelle vous avez participé est terminée (résultat et classement).',
            'types'    => ['game.completed'],
            'defaults' => ['in_app' => true, 'push' => false, 'email' => false],
        ],
        'competition' => [
            'label'    => 'Compétitions',
            'help'     => 'Votre prochain match de tableau est prêt, vous êtes qualifié(e) ou éliminé(e).',
            'types'    => ['competition.match_ready', 'competition.result'],
            'defaults' => ['in_app' => true, 'push' => false, 'email' => false],
        ],
        'lobby_activity' => [
            'label'    => 'Activité des salons de jeu',
            'help'     => 'Un joueur rejoint votre salon, accepte votre invitation ou la partie démarre.',
            'types'    => ['lobby.join', 'lobby.invite_accepted', 'lobby.launch'],
            'defaults' => ['in_app' => true, 'push' => false, 'email' => false],
        ],
        'space_activity' => [
            'label'    => 'Réponses à vos invitations',
            'help'     => 'Une personne invitée accepte ou refuse de rejoindre votre espace.',
            'types'    => ['space.invite_accepted', 'space.invite_declined'],
            'defaults' => ['in_app' => true, 'push' => false, 'email' => false],
        ],
        'ticket' => [
            'label'    => 'Tickets de contact',
            'help'     => 'Un ticket vous est attribué.',
            'types'    => ['ticket.assigned'],
            'defaults' => ['in_app' => true, 'push' => false, 'email' => false],
            'staff'    => true,
        ],
    ];

    /** Type de notification → catégorie (null : type non configurable, toujours dans l'appli). */
    public static function categoryOf(string $type): ?string
    {
        foreach (self::CATEGORIES as $key => $category) {
            if (in_array($type, $category['types'], true)) {
                return $key;
            }
        }

        return null;
    }

    /**
     * Canaux actifs pour un compte, catégorie par catégorie.
     *
     * @return array<string, array{in_app: bool, push: bool, email: bool}>
     */
    public static function forUser(int $userId): array
    {
        $saved = DB::table('notification_preferences')->where('user_id', $userId)->get()->keyBy('category');
        $result = [];
        foreach (self::CATEGORIES as $key => $category) {
            $row = $saved[$key] ?? null;
            $result[$key] = $row === null ? $category['defaults'] : [
                'in_app' => (bool) $row->in_app,
                'push'   => (bool) $row->push,
                'email'  => (bool) $row->email,
            ];
        }

        return $result;
    }

    /** @return array{in_app: bool, push: bool, email: bool} */
    public static function channels(int $userId, string $type): array
    {
        $category = self::categoryOf($type);
        if ($category === null) {
            return ['in_app' => true, 'push' => false, 'email' => false];
        }
        $row = DB::table('notification_preferences')->where(['user_id' => $userId, 'category' => $category])->first();

        return $row === null ? self::CATEGORIES[$category]['defaults'] : [
            'in_app' => (bool) $row->in_app,
            'push'   => (bool) $row->push,
            'email'  => (bool) $row->email,
        ];
    }

    /**
     * Enregistre les choix (catégorie → canaux cochés). Une catégorie absente garde sa valeur ;
     * un choix identique aux valeurs par défaut efface la ligne.
     *
     * @param array<string, array<string, mixed>> $choices
     */
    public static function save(int $userId, array $choices): void
    {
        foreach (self::CATEGORIES as $key => $category) {
            if (!array_key_exists($key, $choices) || !is_array($choices[$key])) {
                continue;
            }
            $values = [];
            foreach (array_keys(self::CHANNELS) as $channel) {
                $values[$channel] = filter_var($choices[$key][$channel] ?? false, FILTER_VALIDATE_BOOLEAN);
            }
            if ($values === $category['defaults']) {
                DB::table('notification_preferences')->where(['user_id' => $userId, 'category' => $key])->delete();
                continue;
            }
            DB::table('notification_preferences')->upsert(
                ['user_id' => $userId, 'category' => $key] + $values,
                ['user_id', 'category'],
                array_keys(self::CHANNELS)
            );
        }
    }

    /**
     * Catégories visibles pour un compte (les tickets ne concernent que le personnel).
     *
     * @return array<string, array<string, mixed>>
     */
    public static function visibleCategories(bool $isStaff): array
    {
        return array_filter(self::CATEGORIES, static fn (array $c): bool => $isStaff || empty($c['staff']));
    }
}
