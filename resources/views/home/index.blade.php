@extends('layouts.main')

@section('content')
<div class="hero">
    <h1>🎲 Gérez vos parties de jeux</h1>
    <p>Enregistrez vos scores, suivez vos statistiques et comparez-vous avec vos amis. Tarot, Belotte, Yams et bien plus encore !</p>
    <div class="btn-group">
        @if (feature_enabled('registration'))
        <a href="/register" class="btn btn-primary btn-lg">Créer un compte</a>
        @endif
        <a href="/login" class="btn btn-outline btn-lg">Se connecter</a>
    </div>
</div>

<div class="container">
    <div class="features-grid">
        <div class="feature-card">
            <div class="feature-icon">🎮</div>
            <h3>Gestion de parties</h3>
            <p>Créez et gérez vos parties avec un nombre illimité de joueurs et de manches.</p>
        </div>
        <div class="feature-card">
            <div class="feature-icon">📊</div>
            <h3>Statistiques détaillées</h3>
            <p>Consultez les statistiques de jeu : victoires, scores moyens, classements et plus.</p>
        </div>
        <div class="feature-card">
            <div class="feature-icon">👥</div>
            <h3>Espaces de jeu</h3>
            <p>Créez des espaces pour organiser vos parties entre amis, en famille ou en club.</p>
        </div>
        <div class="feature-card">
            <div class="feature-icon">🃏</div>
            <h3>Tous types de jeux</h3>
            <p>Configurez vos propres types de jeux avec des conditions de victoire personnalisées.</p>
        </div>
        <div class="feature-card">
            <div class="feature-icon">📱</div>
            <h3>Responsive</h3>
            <p>Utilisez l'application sur votre téléphone, tablette ou ordinateur.</p>
        </div>
        <div class="feature-card">
            <div class="feature-icon">🔒</div>
            <h3>Sécurisé</h3>
            <p>Vos données sont protégées avec les meilleures pratiques de sécurité web.</p>
        </div>
    </div>
</div>
@endsection
