<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light dark">
    <title>{{ $title ?? 'Session' }} - Compétition Scores</title>
    @include('partials.meta', ['noindex' => true])
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" integrity="sha384-XGjxtQfXaH2tnPFa9x+ruJTuLE3Aa6LhHSWRr1XeTyhezb4abCG4ccI5AkVDxqC+" crossorigin="anonymous">
    @include('partials.assets')
</head>
<body>
    <a href="#main-content" class="skip-link">Aller au contenu</a>
    <!-- Barre de navigation minimale -->
    <nav class="navbar" aria-label="Navigation principale">
        <div class="container navbar-container">
            <a href="/competition/login" class="navbar-brand">🏆 Compétition</a>
            <div class="navbar-menu">
                @php $sessionData = session()->get('competition_session'); @endphp
                @if ($sessionData)
                    <span class="text-muted text-small" style="margin-right:0.5rem;">
                        {{ $sessionData['competition_name'] }} — Session #{!! (int) $sessionData['session_number'] !!}
                        ({{ $sessionData['referee_name'] }})
                    </span>
                    <a href="/competition/dashboard" class="navbar-link">Tableau de bord</a>
                    <a href="/competition/logout" class="btn btn-sm btn-outline">Déconnexion</a>
                @endif
            </div>
        </div>
    </nav>

    @include('partials.site_banners')

    <main class="main-content" id="main-content" tabindex="-1">
        <div class="container">
            @include('partials.flash')
            @yield('content')
        </div>
    </main>

    <footer class="footer">
        <div class="container">
            <p>&copy; {!! date('Y') !!} Scores - Compétition</p>
        </div>
    </footer>
</body>
</html>
