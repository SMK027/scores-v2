@extends('layouts.main')

@section('content')
<div class="page-header">
    <h1>Types de jeux</h1>
    @if (in_array($spaceRole, ['admin', 'manager', 'member']))
        <a href="/spaces/{!! $currentSpace['id'] !!}/game-types/create" class="btn btn-primary">+ Nouveau type</a>
    @endif
</div>

@if (empty($gameTypes))
    <div class="empty-state">
        <div class="empty-icon">🃏</div>
        <p>Aucun type de jeu défini.<br>Ajoutez vos premiers jeux (Tarot, Belotte, Yams, etc.) !</p>
        @if (in_array($spaceRole, ['admin', 'manager', 'member']))
            <a href="/spaces/{!! $currentSpace['id'] !!}/game-types/create" class="btn btn-primary">Créer un type de jeu</a>
        @endif
    </div>
@else
    <div class="card-grid">
        @foreach ($gameTypes as $gt)
            @php $isGlobal = !empty($gt['is_global']); @endphp
            <div class="card">
                <div class="card-body">
                    <h3>{{ $gt['name'] }}</h3>
                    @if ($gt['description'])
                        <p class="text-muted text-small">{{ truncate($gt['description'], 100) }}</p>
                    @endif
                    <div class="d-flex align-center gap-1 flex-wrap mt-1">
                        @if ($isGlobal)
                            <span class="badge badge-warning">Global</span>
                        @endif
                        <span class="badge badge-info">{!! win_condition_label($gt['win_condition']) !!}</span>
                        <span class="text-muted text-small">{!! $gt['min_players'] !!}-{!! $gt['max_players'] ?? '∞' !!} joueurs</span>
                        <span class="text-muted text-small">🎮 {!! $gt['game_count'] !!} partie(s)</span>
                        @if (!empty($gt['avg_round_duration']))
                            <span class="text-muted text-small">⏱️ ~{!! format_duration((int) $gt['avg_round_duration']) !!}/manche</span>
                        @endif
                    </div>
                </div>
                @if (!$isGlobal && in_array($spaceRole, ['admin', 'manager']))
                    <div class="card-footer">
                        <a href="/spaces/{!! $currentSpace['id'] !!}/game-types/{!! $gt['id'] !!}/edit" class="btn btn-sm btn-outline">Modifier</a>
                        <a href="/spaces/{!! $currentSpace['id'] !!}/game-types/{!! $gt['id'] !!}/replace" class="btn btn-sm btn-outline-warning">Remplacer</a>
                        <form method="POST" action="/spaces/{!! $currentSpace['id'] !!}/game-types/{!! $gt['id'] !!}/delete" style="display:inline;">
                            {!! csrf_field() !!}
                            <button type="submit" class="btn btn-sm btn-outline-danger"
                                    data-confirm="Supprimer ce type de jeu ?">Supprimer</button>
                        </form>
                    </div>
                @endif
            </div>
        @endforeach
    </div>
@endif
@endsection
