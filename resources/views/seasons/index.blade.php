@extends('layouts.main')

@section('content')
@php
    $stateLabel = ['current' => 'En cours', 'upcoming' => 'À venir', 'past' => 'Terminée'];
    $stateBadge = ['current' => 'badge-success', 'upcoming' => 'badge-info', 'past' => 'badge-secondary'];
@endphp
<div class="page-header">
    <h1>🗓️ Saisons</h1>
    <div class="d-flex gap-1 flex-wrap">
        <a href="/spaces/{!! (int) $currentSpace['id'] !!}/stats" class="btn btn-outline">← Statistiques</a>
        @if ($canManage)
            <a href="/spaces/{!! (int) $currentSpace['id'] !!}/seasons/create" class="btn btn-primary">+ Nouvelle saison</a>
        @endif
    </div>
</div>

@if (empty($seasons))
    <div class="empty-state">
        <div class="empty-icon">🗓️</div>
        <p>Aucune saison.<br>Une saison borne le classement, les statistiques et les records à une période (par exemple une année), sans rien effacer.</p>
        @if ($canManage)
            <a href="/spaces/{!! (int) $currentSpace['id'] !!}/seasons/create" class="btn btn-primary">Créer une saison</a>
        @endif
    </div>
@else
    <div class="season-list">
        @foreach ($seasons as $season)
            <article class="card season-card">
                <div class="card-body">
                    <div class="d-flex align-center gap-1 flex-wrap">
                        <h2 class="season-title"><a href="/spaces/{!! (int) $currentSpace['id'] !!}/seasons/{!! (int) $season['id'] !!}">{{ $season['name'] }}</a></h2>
                        <span class="badge {{ $stateBadge[$season['state']] }}">{{ $stateLabel[$season['state']] }}</span>
                    </div>
                    <p class="text-muted text-small">Du {{ format_date($season['starts_on'], 'd/m/Y') }} au {{ format_date($season['ends_on'], 'd/m/Y') }}</p>
                    @if (!empty($season['podium']))
                        <ol class="season-podium">
                            @foreach ($season['podium'] as $i => $p)
                                <li><span class="season-medal" aria-hidden="true">{{ ['🥇', '🥈', '🥉'][$i] }}</span>
                                    <strong>{{ $p['name'] }}</strong>
                                    <span class="text-muted">{{ $p['rounds_won'] }} manches gagnées · {{ $p['win_rate'] }} %</span></li>
                            @endforeach
                        </ol>
                    @elseif ($season['state'] !== 'upcoming')
                        <p class="text-muted">Aucune manche terminée pendant cette saison.</p>
                    @endif
                </div>
            </article>
        @endforeach
    </div>
@endif
@endsection
