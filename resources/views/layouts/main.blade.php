<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light dark">
    <title>{{ $title ?? 'Accueil' }} - Scores</title>
    @include('partials.meta')
    <meta name="csrf-token" content="{!! csrf_token() !!}">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" integrity="sha384-XGjxtQfXaH2tnPFa9x+ruJTuLE3Aa6LhHSWRr1XeTyhezb4abCG4ccI5AkVDxqC+" crossorigin="anonymous">
    @include('partials.assets')
</head>
<body>
    <a href="#main-content" class="skip-link">Aller au contenu</a>
    <!-- Barre de navigation -->
    <nav class="navbar" aria-label="Navigation principale">
        <div class="container navbar-container">
            <a href="/" class="navbar-brand"><img src="/icon.svg" alt="" width="28" height="28" class="navbar-logo"> Scores</a>
            @if (is_authenticated())
                <button type="button" class="cmdk-trigger" id="cmdkTrigger" aria-haspopup="dialog" aria-controls="commandPalette"
                        aria-keyshortcuts="Control+K Meta+K" title="Recherche globale (Ctrl+K)">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" aria-hidden="true"><circle cx="11" cy="11" r="7"/><path d="m20 20-3.5-3.5"/></svg>
                    <span class="cmdk-trigger-label">Rechercher…</span>
                    <kbd class="cmdk-trigger-kbd" data-cmdk-shortcut>Ctrl K</kbd>
                    <span class="sr-only">(Ctrl+K)</span>
                </button>
            @endif
            <button type="button" class="navbar-toggle" id="navbarToggle" aria-label="Menu" aria-expanded="false" aria-controls="navbarMenu">
                <span></span><span></span><span></span>
            </button>
            <div class="navbar-menu" id="navbarMenu">
                @if (is_authenticated())
                    <a href="/spaces" class="navbar-link">Mes espaces @if ($layoutPendingInvitations > 0) <span class="badge badge-danger" style="font-size:0.7em;vertical-align:middle;">{!! $layoutPendingInvitations !!}</span>@endif</a>
                    <a href="/leaderboard" class="navbar-link">Leaderboard</a>
                    <a href="/profile/calendar" class="navbar-link">Mon calendrier</a>
                    @if ($layoutIsGlobalStaff)
                        <a href="/admin" class="navbar-link">Administration</a>
                    @endif
                    <!-- Cloche de notifications -->
                    <div class="notif-bell" id="notifBell" data-user-id="{!! (int) current_user_id() !!}">
                        <button class="notif-bell-btn" id="notifBellBtn"
                                aria-label="Notifications" aria-expanded="false"
                                title="Notifications">
                            <i class="bi bi-bell"></i>
                            <span class="notif-badge" id="notifBadge" hidden>0</span>
                        </button>
                        <div class="notif-dropdown" id="notifDropdown" hidden>
                            <div class="notif-dropdown-header">
                                <strong>Notifications</strong>
                                <button type="button" id="notifMarkAll" class="btn btn-sm btn-outline"
                                        style="font-size:.75rem;padding:.2rem .6rem;">Tout lire</button>
                            </div>
                            <div class="notif-list" id="notifList">
                                <p class="notif-empty">Chargement…</p>
                            </div>
                        </div>
                    </div>
                    <div class="navbar-user">
                        <a href="/profile" class="navbar-link navbar-profile-link">
                            @if (current_avatar())
                                <img src="{{ current_avatar() }}" alt="" class="navbar-avatar">
                            @else
                                <span class="navbar-avatar navbar-avatar-placeholder">{!! strtoupper(substr(current_username(), 0, 1)) !!}</span>
                            @endif
                            {{ current_username() }}
                        </a>
                        <a href="/logout" class="btn btn-sm btn-outline">Déconnexion</a>
                    </div>
                @else
                    <a href="/login" class="btn btn-sm btn-outline">Connexion</a>
                    @if (feature_enabled('registration'))
                    <a href="/register" class="btn btn-sm btn-primary">Inscription</a>
                    @endif
                @endif
            </div>
        </div>
    </nav>

    @include('partials.site_banners')

    @if (session()->get('impersonator_id'))
    <div style="background:var(--warning,#f59e0b);color:#000;text-align:center;padding:.5rem 1rem;font-weight:600;font-size:.95em;position:sticky;top:0;z-index:1100;">
        🎭 Vous contrôlez le compte de <strong>{{ current_username() }}</strong>
        <form method="POST" action="/admin/stop-impersonate" style="display:inline;margin-left:.75rem;">
            {!! csrf_field() !!}
            <button type="submit" class="btn btn-sm" style="background:#000;color:#fff;padding:.2rem .75rem;font-size:.85em;">✕ Reprendre mon compte</button>
        </form>
    </div>
    @endif

    @if (isset($currentSpace))
    <!-- Layout avec sidebar pour les espaces -->
    <div class="layout-with-sidebar">
        <aside class="sidebar" id="sidebar" aria-label="Menu de l'espace">
            <div class="sidebar-header">
                <h3>{{ $currentSpace['name'] }}</h3>
            </div>
            <nav class="sidebar-nav" aria-label="Sections de l'espace">
                <a href="/spaces/{!! $currentSpace['id'] !!}" class="sidebar-link {!! ($activeMenu ?? '') === 'dashboard' ? 'active' : '' !!}" @if (($activeMenu ?? '') === 'dashboard') aria-current="page"@endif>
                    <span aria-hidden="true">📊</span> Tableau de bord
                </a>
                <a href="/spaces/{!! $currentSpace['id'] !!}/games" class="sidebar-link {!! ($activeMenu ?? '') === 'games' ? 'active' : '' !!}" @if (($activeMenu ?? '') === 'games') aria-current="page"@endif>
                    <span aria-hidden="true">🎮</span> Parties
                </a>
                <a href="/spaces/{!! $currentSpace['id'] !!}/players" class="sidebar-link {!! ($activeMenu ?? '') === 'players' ? 'active' : '' !!}" @if (($activeMenu ?? '') === 'players') aria-current="page"@endif>
                    <span aria-hidden="true">👥</span> Joueurs
                </a>
                <a href="/spaces/{!! $currentSpace['id'] !!}/game-types" class="sidebar-link {!! ($activeMenu ?? '') === 'game-types' ? 'active' : '' !!}" @if (($activeMenu ?? '') === 'game-types') aria-current="page"@endif>
                    <span aria-hidden="true">🃏</span> Types de jeux
                </a>
                @if (feature_enabled('interactive_games'))
                <a href="/spaces/{!! $currentSpace['id'] !!}/play" class="sidebar-link {!! ($activeMenu ?? '') === 'play' ? 'active' : '' !!}" @if (($activeMenu ?? '') === 'play') aria-current="page"@endif>
                    <span aria-hidden="true">🕹️</span> Jouer en ligne
                </a>
                @endif
                <a href="/spaces/{!! $currentSpace['id'] !!}/stats" class="sidebar-link {!! ($activeMenu ?? '') === 'stats' ? 'active' : '' !!}" @if (($activeMenu ?? '') === 'stats') aria-current="page"@endif>
                    <span aria-hidden="true">📈</span> Statistiques
                </a>
                <a href="/spaces/{!! $currentSpace['id'] !!}/search" class="sidebar-link {!! ($activeMenu ?? '') === 'search' ? 'active' : '' !!}" @if (($activeMenu ?? '') === 'search') aria-current="page"@endif>
                    <span aria-hidden="true">🔍</span> Rechercher
                </a>
                @if (feature_enabled('competitions'))
                <a href="/spaces/{!! $currentSpace['id'] !!}/competitions" class="sidebar-link {!! ($activeMenu ?? '') === 'competitions' ? 'active' : '' !!}" @if (($activeMenu ?? '') === 'competitions') aria-current="page"@endif>
                    <span aria-hidden="true">🏆</span> Compétitions
                </a>
                @endif
                @if (isset($spaceRole) && in_array($spaceRole, ['admin', 'manager']))
                <a href="/spaces/{!! $currentSpace['id'] !!}/contact" class="sidebar-link {!! ($activeMenu ?? '') === 'contact' ? 'active' : '' !!}" @if (($activeMenu ?? '') === 'contact') aria-current="page"@endif>
                    <span aria-hidden="true">📬</span> Contact
                </a>
                <a href="/spaces/{!! $currentSpace['id'] !!}/members" class="sidebar-link {!! ($activeMenu ?? '') === 'members' ? 'active' : '' !!}" @if (($activeMenu ?? '') === 'members') aria-current="page"@endif>
                    <span aria-hidden="true">⚙️</span> Membres
                </a>
                <a href="/spaces/{!! $currentSpace['id'] !!}/edit" class="sidebar-link {!! ($activeMenu ?? '') === 'settings' ? 'active' : '' !!}" @if (($activeMenu ?? '') === 'settings') aria-current="page"@endif>
                    <span aria-hidden="true">🔧</span> Paramètres
                </a>
                @endif
            </nav>
            <div class="sidebar-footer">
                <a href="/spaces" class="sidebar-link">← Retour aux espaces</a>
            </div>
        </aside>
        <main class="main-content with-sidebar" id="main-content" tabindex="-1">
            @include('partials.flash')
            @include('partials.supervision_banner')
            @if (!empty($layoutUserRestrictionLabels))
            <div class="alert alert-warning alert-persistent" style="border-left:4px solid var(--warning,#f59e0b);margin-bottom:1rem;">
                <strong>⚠️ Des restrictions sont actives sur votre compte :</strong>
                <ul style="margin:0.5rem 0 0 1.25rem;">
                    @foreach ($layoutUserRestrictionLabels as $__label)
                        <li>{{ $__label }}</li>
                    @endforeach
                </ul>
                @if (!empty($layoutUserRestrictionReason))
                    <span class="text-muted">Motif : {{ (string) $layoutUserRestrictionReason }}</span>
                @endif
            </div>
            @endif
            @if (!empty($layoutSpaceRestrictions))
            <div class="alert alert-warning alert-persistent" style="border-left:4px solid var(--danger,#dc3545);margin-bottom:1rem;">
                <strong>⚠️ Certaines fonctionnalités de cet espace sont temporairement restreintes par l'administration du site.</strong>
                @if (!empty($currentSpace['restriction_reason']))
                    <br><span class="text-muted">Motif : {{ $currentSpace['restriction_reason'] }}</span>
                @endif
            </div>
            @endif
            @php
 if (!empty($currentSpace['scheduled_deletion_at'])):
                $__delParis = new \DateTimeZone('Europe/Paris');
                $__delDt = new \DateTimeImmutable($currentSpace['scheduled_deletion_at'], $__delParis);
                $__delIso = $__delDt->format('c');
            
@endphp
            <div class="alert alert-danger alert-persistent" style="border-left:4px solid var(--danger,#dc3545);margin-bottom:1rem;">
                <div>
                    <strong>💣 Cet espace est programmé pour suppression le {!! $__delDt->format('d/m/Y à H:i') !!} (heure de Paris).</strong>
                    @if (!empty($currentSpace['deletion_reason']))
                        <br><span class="text-muted">Motif : {{ $currentSpace['deletion_reason'] }}</span>
                    @endif
                    <br><span id="deletion-countdown" style="font-weight:bold;font-size:1.1em;color:var(--danger,#dc3545);"></span>
                </div>
            </div>
            <script>
            (function(){
                var target = new Date({!! json_encode($__delIso) !!}).getTime();
                var el = document.getElementById('deletion-countdown');
                function update(){
                    var diff = target - Date.now();
                    if(diff <= 0){ el.textContent = '⏰ Délai expiré — suppression imminente'; return; }
                    var d = Math.floor(diff/86400000);
                    var h = Math.floor((diff%86400000)/3600000);
                    var m = Math.floor((diff%3600000)/60000);
                    var s = Math.floor((diff%60000)/1000);
                    var parts = [];
                    if(d > 0) parts.push(d + 'j');
                    parts.push(h + 'h');
                    parts.push(m + 'min');
                    parts.push(s + 's');
                    el.textContent = '⏳ Suppression dans ' + parts.join(' ');
                }
                update();
                setInterval(update, 1000);
            })();
            </script>
            @endif
            @yield('content')
        </main>
    </div>
    @else
    <!-- Layout standard sans sidebar -->
    <main class="main-content" id="main-content" tabindex="-1">
        <div class="container">
            @include('partials.flash')
            @include('partials.supervision_banner')
            @if (!empty($layoutUserRestrictionLabels))
            <div class="alert alert-warning alert-persistent" style="border-left:4px solid var(--warning,#f59e0b);margin-bottom:1rem;">
                <strong>⚠️ Des restrictions sont actives sur votre compte :</strong>
                <ul style="margin:0.5rem 0 0 1.25rem;">
                    @foreach ($layoutUserRestrictionLabels as $__label)
                        <li>{{ $__label }}</li>
                    @endforeach
                </ul>
                @if (!empty($layoutUserRestrictionReason))
                    <span class="text-muted">Motif : {{ (string) $layoutUserRestrictionReason }}</span>
                @endif
            </div>
            @endif
            @yield('content')
        </div>
    </main>
    @endif

    <!-- Pied de page -->
    <footer class="footer">
        <div class="container">
            <p>&copy; {!! date('Y') !!} Scores - Application de gestion de parties de jeux</p>
            <p style="margin-top: 0.4rem;">
                <a href="/legal" style="color: var(--gray); text-decoration: underline;">Conditions Générales d'Utilisation</a>
            </p>
        </div>
    </footer>
    @if (is_authenticated())
        @include('partials.command_palette')
    @endif
</body>
</html>
