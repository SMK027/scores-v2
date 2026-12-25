{{-- Description, partage (Open Graph / Twitter), icônes et indexation.
     Variables facultatives des vues : $metaDescription, $metaImage (URL absolue), $noindex. --}}
@php
    $__metaTitle = ($title ?? 'Accueil') . ' - Scores';
    $__metaDescription = $metaDescription ?? 'Scores : enregistrez vos parties de jeux de société et de cartes, suivez les manches, les classements et les statistiques de votre groupe.';
    $__metaImage = $metaImage ?? url('/og-image.jpg');
    // Pages de compte, d'espace, d'arbitrage et d'administration : hors des moteurs de recherche.
    $__noindex = $noindex ?? (isset($currentSpace) || request()->is('admin*', 'competition*', 'spaces*', 'profile', 'profile/*', 'leaderboard*', 'notifications*'));
@endphp
    <meta name="description" content="{{ $__metaDescription }}">
@if ($__noindex)
    <meta name="robots" content="noindex, nofollow">
@else
    <link rel="canonical" href="{{ url()->current() }}">
@endif
    <meta property="og:site_name" content="Scores">
    <meta property="og:locale" content="fr_FR">
    <meta property="og:type" content="website">
    <meta property="og:title" content="{{ $__metaTitle }}">
    <meta property="og:description" content="{{ $__metaDescription }}">
    <meta property="og:url" content="{{ url()->current() }}">
    <meta property="og:image" content="{{ $__metaImage }}">
    <meta property="og:image:width" content="1200">
    <meta property="og:image:height" content="630">
    <meta property="og:image:alt" content="Scores : parties, manches et classements">
    <meta name="twitter:card" content="summary_large_image">
    <meta name="theme-color" content="#4361ee" media="(prefers-color-scheme: light)">
    <meta name="theme-color" content="#1b202b" media="(prefers-color-scheme: dark)">
    <link rel="icon" href="/favicon.ico" sizes="48x48">
    <link rel="icon" href="/icon.svg" type="image/svg+xml">
    <link rel="apple-touch-icon" href="/apple-touch-icon.png">
    <link rel="manifest" href="/site.webmanifest">
