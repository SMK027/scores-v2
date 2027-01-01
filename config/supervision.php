<?php

/*
 * Plateforme de supervision centralisée (package leofranz/supervision-client).
 *
 * Les opérations sensibles de l'administration exigent la validation d'un superviseur habilité
 * (identifiant + PIN, badge scanné ou approbation sur mobile) : voir les routes « supervised »
 * de routes/web.php (App\Http\Middleware\Supervised) et la prise de contrôle de compte
 * (App\Http\Middleware\SuperviseImpersonation).
 */
return [
    // URL de la plateforme centrale et clé d'API de l'application Scores.
    'url' => env('SUPERVISION_URL', 'https://supervision.leofranz.fr'),
    'key' => env('SUPERVISION_KEY'),

    // Désactive l'exigence de supervision (tests automatisés uniquement : jamais en production).
    'enabled' => (bool) env('SUPERVISION_ENABLED', true),

    // Délai max (secondes) avant de basculer sur la copie locale.
    'timeout' => (float) env('SUPERVISION_TIMEOUT', 3),

    // Fallback local : vérification sur la dernière synchronisation si la plateforme est injoignable.
    'fallback' => [
        'enabled' => (bool) env('SUPERVISION_FALLBACK', true),
        // Âge maximum (heures) de la copie locale utilisable ; null = illimité.
        'max_age' => env('SUPERVISION_FALLBACK_MAX_AGE', 168),
        'max_attempts' => 5,
        'lock_seconds' => 900,
    ],

    // Copie locale chiffrée et validations en attente de remontée.
    'storage_path' => env('SUPERVISION_STORAGE_PATH', storage_path('app/private/supervision')),

    // Synchronisation planifiée (cron du conteneur) ; seulement une fois la clé renseignée.
    'schedule' => env('SUPERVISION_KEY') ? env('SUPERVISION_SCHEDULE', '*/5 * * * *') : null,

    /*
     * Catalogue des opérations supervisées, déclaré à la plateforme par `php artisan supervision:sync`.
     * Les libellés ne contiennent pas de virgule : ils sont passés en paramètre de middleware.
     */
    'permissions' => [
        // Site
        'site.maintenance' => ['label' => 'Activer ou désactiver le mode maintenance', 'group' => 'Site'],
        'site.features' => ['label' => 'Activer ou désactiver des fonctionnalités du site', 'group' => 'Site'],

        // Comptes et sanctions
        'users.ban' => ['label' => 'Bannir un compte ou lever un bannissement', 'group' => 'Comptes et sanctions'],
        'ips.ban' => ['label' => 'Bannir une adresse IP ou lever un bannissement', 'group' => 'Comptes et sanctions'],
        'users.restrictions' => ['label' => 'Restreindre les fonctionnalités d\'un compte', 'group' => 'Comptes et sanctions'],
        'spaces.restrictions' => ['label' => 'Restreindre les fonctionnalités d\'un espace', 'group' => 'Comptes et sanctions'],
        'users.role' => ['label' => 'Changer le rôle global d\'un compte', 'group' => 'Comptes et sanctions'],
        'users.impersonate' => ['label' => 'Prendre le contrôle d\'un compte', 'group' => 'Comptes et sanctions'],
        'users.reset_password' => ['label' => 'Réinitialiser le mot de passe d\'un compte', 'group' => 'Comptes et sanctions'],

        // Espaces et données
        'spaces.schedule_deletion' => ['label' => 'Programmer la suppression d\'un espace', 'group' => 'Espaces et données'],
        'spaces.import' => ['label' => 'Importer des données dans un espace (écrase l\'existant)', 'group' => 'Espaces et données'],
        'players.restore' => ['label' => 'Restaurer un joueur supprimé', 'group' => 'Espaces et données'],

        // Réglages de sécurité
        'security.password_policy' => ['label' => 'Modifier la politique de mot de passe', 'group' => 'Réglages de sécurité'],
        'security.fail2ban' => ['label' => 'Modifier la protection Fail2ban', 'group' => 'Réglages de sécurité'],
        'settings.leaderboard' => ['label' => 'Modifier les critères du classement global', 'group' => 'Réglages de sécurité'],
        'settings.game_types' => ['label' => 'Gérer les types de jeux globaux', 'group' => 'Réglages de sécurité'],

        // Modération
        'moderation.impersonation_action' => [
            'label' => 'Action effectuée pendant une prise de contrôle de compte',
            'group' => 'Modération',
            'description' => 'Toute modification faite par un membre du staff connecté au compte d\'un utilisateur',
        ],
    ],

    /*
     * Mode superviseur permanent (habilitation « supervision.permanent », déclarée par `supervision:sync`) :
     * un superviseur s'identifie une fois, les opérations supervisées suivantes sont validées en son nom
     * jusqu'à la fermeture, 15 min d'inactivité ou 8 h. L'activité est suivie sur les pages d'administration
     * (middleware « supervision.activity » du groupe admin de routes/web.php).
     */
    'permanent' => [
        'enabled' => (bool) env('SUPERVISION_PERMANENT', true),
        'permission' => 'supervision.permanent',
        'label' => 'Ouvrir le mode superviseur permanent',
        'touch_every' => 60,
    ],

    // Messagerie : annonces de la plateforme et fils de discussion du staff (tableau de bord d'administration).
    'messaging' => [
        'cache' => 60,
    ],

    /*
     * Comptes raccordés : l'utilisateur connecté est transmis à la plateforme (« user:42 »). Un superviseur
     * raccordé à un compte ne valide pas les opérations faites avec ce compte (sauf administrateur de la plateforme).
     */
    'accounts' => [
        'enabled' => (bool) env('SUPERVISION_ACCOUNTS', true),
        'prefix' => 'user:',
        'cache' => 300,
    ],

    // Champs lus par le middleware « supervised » et le composant <x-supervision::fields />.
    'fields' => [
        'identifier' => 'supervisor_identifier',
        'pin' => 'supervisor_pin',
    ],

    // Page « Validation superviseur requise », intégrée au gabarit principal et aux classes de resources/css.
    'ui' => [
        'route_prefix' => 'supervision',
        // Mêmes exigences que les pages connectées (compte actif, double authentification du staff) :
        // messagerie, compte raccordé et appels sont liés à l'utilisateur connecté.
        'route_middleware' => ['web', 'auth.user', \App\Http\Middleware\EnsureTwoFactor::class],
        'layout' => 'layouts.main',
        'section' => 'content',
        'stylesheet' => false,
        'mobile' => (bool) env('SUPERVISION_UI_MOBILE', true),
        'ttl' => 10,
        'classes' => [
            'page' => 'card supervision-card',
            'title' => '',
            'summary' => 'text-muted',
            'form' => '',
            'fieldset' => '',
            'legend' => 'form-label',
            'group' => 'form-group',
            'label' => 'form-label',
            'input' => 'form-control',
            'input_error' => '',
            'help' => 'form-hint',
            'error' => 'form-error',
            'actions' => 'd-flex gap-1 flex-wrap',
            'submit' => 'btn btn-primary',
            'cancel' => 'btn btn-outline',
            'banner' => 'alert alert-info alert-persistent supervision-banner',
            'announcement' => 'alert alert-persistent supervision-announcement',
        ],
    ],

    'prune_permissions' => false,
];
