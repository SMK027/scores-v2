<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ $title ?? 'Session' }} - Compétition Scores</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" integrity="sha384-XGjxtQfXaH2tnPFa9x+ruJTuLE3Aa6LhHSWRr1XeTyhezb4abCG4ccI5AkVDxqC+" crossorigin="anonymous">
    <link rel="stylesheet" href="/css/style.css?v={!! filemtime(public_path('/css/style.css')) !!}">
</head>
<body>
    <!-- Barre de navigation minimale -->
    <nav class="navbar">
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

    <main class="main-content">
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

    <script src="/js/app.js?v={!! filemtime(public_path('/js/app.js')) !!}"></script>
</body>
</html>
