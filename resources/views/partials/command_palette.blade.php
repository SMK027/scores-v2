{{-- Recherche globale (Ctrl+K / Cmd+K) : comportement dans resources/js/modules/command-palette.js.
     Les pages et actions sont listées ici selon les droits ; les données viennent de /search/global. --}}
@php
    $cmd = static fn (string $label, string $url, string $group, string $icon = '', string $keywords = '') => compact('label', 'url', 'group', 'icon', 'keywords');
    $commands = [];

    if (isset($currentSpace)) {
        $sid = (int) $currentSpace['id'];
        $sname = (string) $currentSpace['name'];
        $role = $spaceRole ?? null;
        if (in_array($role, ['admin', 'manager', 'member'], true)) {
            $commands[] = $cmd('Nouvelle partie', "/spaces/{$sid}/games/create", 'Actions', '🎮', 'créer ajouter partie jeu');
            $commands[] = $cmd('Nouveau type de jeu', "/spaces/{$sid}/game-types/create", 'Actions', '🃏', 'créer ajouter type jeu');
        }
        if (in_array($role, ['admin', 'manager'], true)) {
            $commands[] = $cmd('Ajouter un joueur', "/spaces/{$sid}/players/create", 'Actions', '👤', 'créer nouveau joueur');
        }
        foreach ([
            ['Tableau de bord', '', '📊', 'accueil'],
            ['Parties', '/games', '🎮', 'historique'],
            ['Joueurs', '/players', '👥', ''],
            ['Types de jeux', '/game-types', '🃏', ''],
            ...(feature_enabled('interactive_games') ? [['Jouer en ligne', '/play', '🕹️', 'morpion yams salon lobby']] : []),
            ['Statistiques', '/stats', '📈', 'classement stats'],
            ['Rechercher dans l\'espace', '/search', '🔍', 'commentaires'],
            ...(feature_enabled('competitions') ? [['Compétitions', '/competitions', '🏆', 'tournoi']] : []),
        ] as [$label, $path, $icon, $kw]) {
            $commands[] = $cmd($label, "/spaces/{$sid}{$path}", $sname, $icon, $kw);
        }
        if (in_array($role, ['admin', 'manager'], true)) {
            $commands[] = $cmd('Contact', "/spaces/{$sid}/contact", $sname, '📬', 'tickets messages');
            $commands[] = $cmd('Membres', "/spaces/{$sid}/members", $sname, '⚙️', 'inviter invitation');
            $commands[] = $cmd('Paramètres de l\'espace', "/spaces/{$sid}/edit", $sname, '🔧', 'réglages modifier');
        }
    }

    foreach ([
        ['Mes espaces', '/spaces', '🗂️', 'accueil invitations'],
        ...(feature_enabled('space_creation') ? [['Créer un espace', '/spaces/create', '➕', 'nouveau espace']] : []),
        ['Leaderboard', '/leaderboard', '🏅', 'classement global'],
        ['Mon calendrier', '/profile/calendar', '📅', 'historique agenda'],
        ['Mon profil', '/profile', '👤', 'compte'],
        ['Modifier mon profil', '/profile/edit', '✏️', 'compte mot de passe avatar'],
    ] as [$label, $url, $icon, $kw]) {
        $commands[] = $cmd($label, $url, 'Navigation', $icon, $kw);
    }
    if (!empty($layoutIsGlobalStaff)) {
        $commands[] = $cmd('Administration', '/admin', 'Administration', '🛡️', 'admin tableau de bord');
        $commands[] = $cmd('Utilisateurs', '/admin/users', 'Administration', '👥', 'admin comptes');
        $commands[] = $cmd('Espaces (administration)', '/admin/spaces', 'Administration', '🗂️', 'admin');
    }
@endphp
<div class="cmdk" id="commandPalette" hidden
     data-search-url="/search/global"
     data-commands='@json($commands)'>
    <div class="cmdk-backdrop" data-cmdk-close></div>
    <div class="cmdk-dialog" role="dialog" aria-modal="true" aria-labelledby="cmdkTitle">
        <h2 class="sr-only" id="cmdkTitle">Recherche globale</h2>
        <div class="cmdk-search">
            <input type="text" class="cmdk-input" id="cmdkInput"
                   role="combobox" aria-expanded="true" aria-controls="cmdkList" aria-autocomplete="list"
                   autocomplete="off" spellcheck="false"
                   placeholder="Rechercher un espace, un joueur, une partie, une page…">
            <button type="button" class="cmdk-esc" data-cmdk-close aria-label="Fermer la recherche"><kbd class="cmdk-esc-kbd">Échap</kbd><span class="cmdk-esc-text">Fermer</span></button>
        </div>
        <div class="cmdk-list" id="cmdkList" role="listbox" aria-label="Résultats"></div>
        <div class="cmdk-footer" aria-hidden="true">
            <span><kbd>↑</kbd><kbd>↓</kbd> naviguer</span>
            <span><kbd>Entrée</kbd> ouvrir</span>
            <span><kbd>Ctrl</kbd><kbd>Entrée</kbd> nouvel onglet</span>
        </div>
        <div class="sr-only" id="cmdkStatus" aria-live="polite"></div>
    </div>
</div>
