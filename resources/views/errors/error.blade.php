<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="color-scheme" content="light dark">
    <title>{{ $title }} - Scores</title>
    @include('partials.assets')
</head>
<body>
    <div class="error-page">
        <h1>{{ $code }}</h1>
        <p>{{ $message }}</p>
        <a href="/" class="btn btn-primary">Retour à l'accueil</a>
    </div>
</body>
</html>
