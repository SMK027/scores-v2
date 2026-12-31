@extends('layouts.main')

@section('content')
<div class="stats-page">
<div class="page-header">
    <h1>📊 Statistiques</h1>
    <div class="d-flex gap-1 flex-wrap align-center">
        @include('partials.season_select', ['path' => '/spaces/' . (int) $currentSpace['id'] . '/stats'])
        <a href="/spaces/{!! (int) $currentSpace['id'] !!}/seasons" class="btn btn-outline">🗓️ Saisons</a>
        <a href="/spaces/{!! (int) $currentSpace['id'] !!}/records{{ $selectedSeason ? '?season=' . (int) $selectedSeason['id'] : '' }}" class="btn btn-outline">🥇 Records</a>
    </div>
</div>
@if ($selectedSeason)
    <div class="alert alert-info mb-3">Saison <strong>{{ $selectedSeason['name'] }}</strong> ({{ format_date($selectedSeason['starts_on'], 'd/m/Y') }} – {{ format_date($selectedSeason['ends_on'], 'd/m/Y') }}) : le joueur le plus actif et le top joueurs portent sur cette période ; les autres chiffres couvrent tout l'historique.</div>
@endif

<!-- Vue d'ensemble -->
<div class="stats-grid mb-3">
    <div class="stat-card">
        <div class="stat-value">{!! $overview['total_games'] !!}</div>
        <div class="stat-label">Parties</div>
    </div>
    <div class="stat-card">
        <div class="stat-value">{!! $overview['completed_games'] !!}</div>
        <div class="stat-label">Terminées</div>
    </div>
    <div class="stat-card">
        <div class="stat-value">{!! $overview['active_games'] !!}</div>
        <div class="stat-label">En cours</div>
    </div>
    <div class="stat-card">
        <div class="stat-value">{!! $overview['total_players'] !!}</div>
        <div class="stat-label">Joueurs</div>
    </div>
    <div class="stat-card">
        <div class="stat-value">{!! $overview['total_game_types'] !!}</div>
        <div class="stat-label">Types de jeu</div>
    </div>
    <div class="stat-card">
        <div class="stat-value">{!! $overview['total_rounds'] !!}</div>
        <div class="stat-label">Manches</div>
    </div>
</div>

<!-- Joueur le plus actif -->
<div class="card mb-3">
    <div class="card-header"><h3>🔥 Joueur le plus actif</h3></div>
    <div class="card-body">
        @if (empty($mostActivePlayer))
            <p class="text-muted text-center">Aucune activité joueur pour le moment.</p>
        @else
            <div class="most-active-panel">
                <div class="most-active-main">
                    <p class="most-active-name">🥇 {{ $mostActivePlayer['name'] }}</p>
                    <p class="most-active-subtitle">
                        Classement basé sur les manches jouées dans cet espace.
                        Taux = manches gagnées / manches jouées.
                    </p>
                </div>
                <div class="most-active-metrics">
                    <span class="badge badge-primary">Manches jouées : {!! (int) $mostActivePlayer['rounds_played'] !!}</span>
                    <span class="badge badge-success">Manches gagnées : {!! (int) $mostActivePlayer['rounds_won'] !!}</span>
                    <span class="badge badge-info">Taux : {!! number_format((float) $mostActivePlayer['win_rate'], 1, ',', ' ') !!} %</span>
                </div>
            </div>
        @endif
    </div>
</div>

<div class="stats-duo-grid">

    <!-- Top joueurs -->
    <div class="card">
        <div class="card-header"><h3>🏆 Top joueurs</h3></div>
        <div class="card-body">
            @if (empty($topPlayers))
                <p class="text-muted text-center">Aucune donnée.</p>
            @else
                <div class="table-responsive">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th scope="col">#</th>
                                <th scope="col">Joueur</th>
                                <th scope="col" class="text-right">Manches gagnées</th>
                                <th scope="col" class="text-right">Manches jouées</th>
                                <th scope="col" class="text-right">Taux</th>
                            </tr>
                        </thead>
                        <tbody>
                            @php
                                $lastWon = null;
                                $displayRank = 0;
                                foreach ($topPlayers as $i => $player):
                                    if ($lastWon === null || $player['rounds_won'] !== $lastWon) {
                                        $displayRank = $i + 1;
                                    }
                                    $lastWon = $player['rounds_won'];
                            
@endphp
                                <tr>
                                    <td>
                                        @if ($displayRank === 1)🥇
                                        @elseif ($displayRank === 2)🥈
                                        @elseif ($displayRank === 3)🥉
                                        @else{!! $displayRank !!}
                                        @endif
                                    </td>
                                    <td class="font-bold">{{ $player['name'] }}</td>
                                    <td class="text-right">{!! $player['rounds_won'] !!}</td>
                                    <td class="text-right">{!! $player['rounds_played'] !!}</td>
                                    <td class="text-right">{!! $player['win_rate'] !!}%</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

    <!-- Dernières parties -->
    <div class="card">
        <div class="card-header"><h3>🎮 Dernières parties</h3></div>
        <div class="card-body">
            @if (empty($recentGames))
                <p class="text-muted text-center">Aucune partie.</p>
            @else
                <div class="table-responsive">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th scope="col">Jeu</th>
                                <th scope="col">Statut</th>
                                <th scope="col">Gagnant</th>
                                <th scope="col" class="text-right">Joueurs</th>
                                <th scope="col" class="text-right">Date</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($recentGames as $game)
                                <tr>
                                    <td>
                                        <a href="/spaces/{!! $currentSpace['id'] !!}/games/{!! $game['id'] !!}">
                                            {{ $game['game_type_name'] }}
                                        </a>
                                    </td>
                                    <td>
                                        @if ($game['status'] === 'completed')
                                            <span class="badge badge-success">Terminée</span>
                                        @elseif ($game['status'] === 'paused')
                                            <span class="badge badge-warning">En pause</span>
                                        @else
                                            <span class="badge badge-info">En cours</span>
                                        @endif
                                    </td>
                                    <td class="font-bold">{{ $game['winner_name'] ?? '—' }}</td>
                                    <td class="text-right">{!! $game['player_count'] !!}</td>
                                    <td class="text-right text-muted text-small">{!! time_ago($game['created_at']) !!}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    </div>

</div>

<!-- Stats par type de jeu -->
<div class="card mt-3 mb-3">
    <div class="card-header"><h3>🎯 Par type de jeu</h3></div>
    <div class="card-body">
        @if (empty($statsByGameType))
            <p class="text-muted text-center">Aucune donnée.</p>
        @else
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col">Type de jeu</th>
                            <th scope="col">Condition de victoire</th>
                            <th scope="col" class="text-right">Parties</th>
                            <th scope="col" class="text-right">Terminées</th>
                            <th scope="col" class="text-right">Manches moy.</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($statsByGameType as $gt)
                            <tr>
                                <td class="font-bold">{{ $gt['name'] }}</td>
                                <td><span class="badge badge-info">{!! win_condition_label($gt['win_condition']) !!}</span></td>
                                <td class="text-right">{!! $gt['total_games'] !!}</td>
                                <td class="text-right">{!! $gt['completed_games'] !!}</td>
                                <td class="text-right">{!! $gt['avg_rounds'] ?? '-' !!}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>

<!-- Évolution du nombre de parties -->
@if (!empty($monthlyActivity))
@php
    $activityLabels = array_map(static fn($m) => $m['label'] ?? $m['month'], $monthlyActivity);
    $activityFull = array_map(static fn($m) => $m['full_label'] ?? $m['label'] ?? $m['month'], $monthlyActivity);
    $activityValues = array_map(static fn($m) => (int) ($m['game_count'] ?? 0), $monthlyActivity);
    $activityTotal = array_sum($activityValues);
@endphp
<div class="card mb-3">
    <div class="card-header"><h3>📈 Évolution des parties jouées</h3></div>
    <div class="card-body">
        {{-- Tracé par resources/js/pages/stats-chart.js, à la taille réelle du conteneur. --}}
        <div class="stats-evolution-chart-wrap" id="gamesEvolutionChart"
             role="img"
             aria-label="Parties jouées par mois, de {{ $activityFull[0] ?? '' }} à {{ $activityFull[count($activityFull) - 1] ?? '' }} : {{ $activityTotal }} au total"
             data-labels='@json($activityLabels)'
             data-full-labels='@json($activityFull)'
             data-values='@json($activityValues)'></div>
        <div class="text-muted text-small mt-1 stats-chart-meta">
            <span>Période : {{ $activityLabels[0] ?? '-' }} → {{ $activityLabels[count($activityLabels) - 1] ?? '-' }}</span>
            <span>Total : {{ $activityTotal }} partie{{ $activityTotal > 1 ? 's' : '' }}</span>
        </div>
    </div>
</div>
@endif
</div>
@endsection
