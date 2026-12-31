<?php

return [

    /*
    | Secret de signature des JWT de l'API mobile (HS256).
    | Doit rester égal à l'ancien APP_KEY pour que les jetons déjà émis restent valides.
    */
    'jwt_secret' => env('JWT_SECRET', 'default_insecure_key'),

    // Secret HMAC des cartes de membre (ancien APP_KEY par défaut via JWT_SECRET).
    'card_secret' => env('CARD_SECRET', env('JWT_SECRET', 'scores-default-insecure-key')),

    // Token serveur Expo (optionnel) pour authentifier les appels à l'API Expo Push.
    'expo_access_token' => env('EXPO_ACCESS_TOKEN'),

    // Délai de grâce (jours) avant suppression effective d'un compte.
    'account_deletion_grace_days' => 15,

    // Origines supplémentaires autorisées par la CSP pour fetch/WebSocket (connect-src).
    'csp_connect_src' => array_values(array_filter(array_map('trim', explode(',', (string) env('CSP_CONNECT_SRC', ''))))),

    /*
    | Temps réel (Laravel Reverb). Actif quand BROADCAST_CONNECTION=reverb.
    | REVERB_HOST/PORT/SCHEME désignent le serveur tel que l'application PHP le joint (réseau Docker) ;
    | REVERB_CLIENT_* tel que le navigateur le joint (domaine public, derrière le proxy). L'origine
    | WebSocket correspondante est ajoutée automatiquement à la CSP.
    */
    'realtime' => [
        'enabled' => env('BROADCAST_CONNECTION') === 'reverb' && env('REVERB_APP_KEY'),
        'key'     => env('REVERB_APP_KEY'),
        'host'    => env('REVERB_CLIENT_HOST', env('REVERB_HOST')),
        'port'    => (int) env('REVERB_CLIENT_PORT', env('REVERB_PORT', 443)),
        'scheme'  => env('REVERB_CLIENT_SCHEME', env('REVERB_SCHEME', 'https')),
    ],

    /*
    | Supervision locale (App\Monitoring) : erreurs regroupées et requêtes lentes, page /admin/monitoring,
    | récapitulatif horaire par email aux superadmins (scores:error-digest).
    */
    /*
    | Double authentification obligatoire pour les rôles admin et superadmin (App\Security\TwoFactor).
    | Ne la désactivez que pour un environnement de développement isolé.
    */
    'two_factor' => [
        'required' => (bool) env('TWO_FACTOR_REQUIRED', true),
    ],

    'monitoring' => [
        'enabled'       => (bool) env('MONITORING_ENABLED', true),
        // Durée (ms) à partir de laquelle une requête SQL est enregistrée comme lente.
        'slow_query_ms' => (int) env('SLOW_QUERY_MS', 1000),
        'digest'        => (bool) env('ERROR_DIGEST', true),
        // Conservation (jours) des erreurs résolues et des requêtes lentes.
        'retention_days' => 30,
    ],
];
