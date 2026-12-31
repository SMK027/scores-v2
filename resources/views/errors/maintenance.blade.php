<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light dark">
    <meta name="robots" content="noindex">
    <title>Maintenance en cours - Scores</title>
    @include('partials.assets')
</head>
<body>
    <main class="error-page" id="main-content">
        <div style="font-size:3rem;" aria-hidden="true">🛠️</div>
        <h1 style="font-size:1.75rem;">Maintenance en cours</h1>
        <p style="white-space:pre-line;max-width:38rem;">{{ $message }}</p>
        @if ($endsAt)
            <p class="text-muted">Retour estimé : <strong>{{ $endsAt->format('d/m/Y à H:i') }}</strong></p>
        @endif
        <p class="text-small text-muted mt-2">
            <a href="/login">Accès équipe</a>
        </p>
    </main>
</body>
</html>
