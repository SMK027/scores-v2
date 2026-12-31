@extends('layouts.main')

@section('content')
@php
    $base = '/spaces/' . (int) $currentSpace['id'] . '/competitions/' . (int) $competition['id'];
    $closed = $competition['status'] === 'closed';
    $stateLabels = [
        'waiting' => ['En attente', 'badge-secondary'],
        'ready'   => ['À jouer', 'badge-warning'],
        'playing' => ['En cours', 'badge-info'],
        'done'    => ['Terminé', 'badge-success'],
        'bye'     => ['Exempt', 'badge-secondary'],
    ];
@endphp
<div class="page-header">
    <div>
        <h1><i class="bi bi-diagram-3" aria-hidden="true"></i> Tableau à élimination directe</h1>
        <p class="text-muted text-small">{{ $competition['name'] }}</p>
    </div>
    <div class="d-flex gap-1 flex-wrap">
        <a href="{{ $base }}" class="btn btn-outline btn-sm">← Compétition</a>
        @if ($isStaff && $bracket !== null)
            <form method="POST" action="{{ $base }}/bracket/delete" class="d-inline">
                {!! csrf_field() !!}
                <button type="submit" class="btn btn-sm btn-outline-danger" data-confirm="Supprimer le tableau ? Les parties déjà jouées restent dans la compétition.">Supprimer le tableau</button>
            </form>
        @endif
    </div>
</div>

@if ($bracket === null)
    @if ($isStaff && !$closed)
        <div class="card mb-3">
            <div class="card-header"><h3>Créer le tableau</h3></div>
            <div class="card-body">
                <p class="text-muted">Les {{ count($seeds) }} inscrits sont placés selon le classement de l'espace (manches gagnées, puis taux de victoire) : la tête de série 1 affronte la dernière, et les meilleures ne peuvent se croiser qu'en fin de tableau. Si le nombre d'inscrits n'est pas une puissance de 2, les meilleures têtes de série sont exemptées du premier tour.</p>
                @if (count($seeds) < 2)
                    <div class="alert alert-warning">Inscrivez au moins 2 joueurs à la compétition pour créer un tableau.</div>
                @else
                    <form method="POST" action="{{ $base }}/bracket" class="bracket-form">
                        {!! csrf_field() !!}
                        <div class="form-group">
                            <label for="bracket-game-type">Type de jeu des matchs</label>
                            <select id="bracket-game-type" name="game_type_id" class="form-control" required>
                                @foreach ($allowedGameTypes as $gt)
                                    <option value="{{ (int) $gt['id'] }}">{{ $gt['name'] }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div class="form-check mb-2">
                            <input type="checkbox" id="bracket-third" name="third_place" value="1" class="form-check-input" @disabled(count($seeds) < 4)>
                            <label for="bracket-third" class="form-check-label">Petite finale (match pour la 3<sup>e</sup> place entre les perdants des demi-finales)</label>
                        </div>
                        <button type="submit" class="btn btn-primary">Créer le tableau</button>
                    </form>
                    <h4 class="mt-3">Têtes de série</h4>
                    <ol class="bracket-seeds">
                        @foreach ($seeds as $seed)
                            <li>{{ $seed['name'] }}</li>
                        @endforeach
                    </ol>
                @endif
            </div>
        </div>
    @else
        <div class="empty-state">
            <p>Aucun tableau à élimination directe pour cette compétition.</p>
        </div>
    @endif
@else
    @if (!empty($bracket['podium']))
        <div class="card mb-3">
            <div class="card-body bracket-podium" aria-label="Podium">
                @foreach ($bracket['podium'] as $step)
                    <div class="bracket-podium-step bracket-podium-{{ $step['place'] }}">
                        <span class="bracket-podium-medal" aria-hidden="true">{{ ['1' => '🥇', '2' => '🥈', '3' => '🥉'][$step['place']] }}</span>
                        <span class="bracket-podium-name">{{ $step['name'] }}</span>
                        <span class="text-muted text-small">{{ $step['place'] === 1 ? 'Vainqueur' : $step['place'] . 'e place' }}</span>
                    </div>
                @endforeach
            </div>
        </div>
    @endif

    <div class="bracket-scroll" tabindex="0" aria-label="Tableau, faites défiler horizontalement">
        <div class="bracket" style="--bracket-rounds: {{ count($bracket['rounds']) }}">
            @foreach ($bracket['rounds'] as $round)
                <section class="bracket-round" aria-labelledby="bracket-round-{{ $round['round'] }}">
                    <h2 class="bracket-round-title" id="bracket-round-{{ $round['round'] }}">{{ $round['name'] }}</h2>
                    <div class="bracket-round-matches {{ $loop->last && $bracket['third_place'] !== null ? 'has-third' : '' }}">
                        @foreach ($round['matches'] as $match)
                            @include('competitions.partials.bracket_match', ['match' => $match])
                        @endforeach
                        @if ($loop->last && $bracket['third_place'] !== null)
                            <div class="bracket-third">
                                <h2 class="bracket-round-title">Petite finale</h2>
                                @include('competitions.partials.bracket_match', ['match' => $bracket['third_place']])
                            </div>
                        @endif
                    </div>
                </section>
            @endforeach
        </div>
    </div>
    <p class="text-muted text-small mt-2">Le vainqueur d'une partie de tableau est qualifié automatiquement quand la partie se termine. En cas d'égalité, de forfait ou d'abandon, un organisateur désigne le vainqueur.</p>
@endif
@endsection
