@extends('layouts.main')

@section('content')
<div class="page-header">
    <h1>Joueurs</h1>
    <div class="d-flex gap-1 flex-wrap align-center">
        @include('partials.season_select', ['path' => '/spaces/' . (int) $currentSpace['id'] . '/players'])
        @include('partials.export_buttons', ['url' => '/spaces/' . (int) $currentSpace['id'] . '/ranking/export', 'query' => $selectedSeason ? ['season' => (int) $selectedSeason['id']] : []])
        @if (in_array($spaceRole, ['admin', 'manager']))
            <a href="/spaces/{!! $currentSpace['id'] !!}/players/create" class="btn btn-primary">+ Ajouter un joueur</a>
        @endif
    </div>
</div>

@if (empty($players))
    <div class="empty-state">
        <div class="empty-icon">👥</div>
        <p>Aucun joueur enregistré.<br>Ajoutez des joueurs pour commencer vos parties !</p>
        @if (in_array($spaceRole, ['admin', 'manager']))
            <a href="/spaces/{!! $currentSpace['id'] !!}/players/create" class="btn btn-primary">Ajouter un joueur</a>
        @endif
    </div>
@else
    <div class="card">
        <div class="card-body">
            <div class="table-responsive" data-table-toolbar="on" data-table-filter-from="q"
                 data-table-filter-label="Rechercher un joueur"
                 data-table-filter-placeholder="Rechercher un joueur ou un compte lié…">
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col">Nom</th>
                            <th scope="col">Compte lié</th>
                            <th scope="col">Manches jouées</th>
                            <th scope="col">Manches gagnées</th>
                            <th scope="col">Taux</th>
                            <th scope="col" class="text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($players as $player)
                            <tr>
                                <td class="font-bold">{{ $player['name'] }}</td>
                                <td class="text-muted">
                                    {!! $player['linked_username'] ? e($player['linked_username']) : '<span class="text-muted">—</span>' !!}
                                </td>
                                <td>{!! $player['rounds_played'] !!}</td>
                                <td>{!! $player['rounds_won'] !!}</td>
                                <td>
                                    @if ($player['rounds_played'] > 0)
                                        <span class="badge badge-success">
                                            {!! round(($player['rounds_won'] / $player['rounds_played']) * 100) !!}%
                                        </span>
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                                <td class="text-right">
                                    @if (in_array($spaceRole, ['admin', 'manager']))
                                        <div class="btn-group">
                                            @if (feature_enabled('member_cards'))
                                            <a href="/spaces/{!! $currentSpace['id'] !!}/players/{!! $player['id'] !!}/card"
                                               class="btn btn-sm btn-outline" title="Carte de membre">🪪</a>
                                            @endif
                                            <a href="/spaces/{!! $currentSpace['id'] !!}/players/{!! $player['id'] !!}/edit"
                                               class="btn btn-sm btn-outline">Modifier</a>
                                            <form class="d-inline" method="POST" action="/spaces/{!! $currentSpace['id'] !!}/players/{!! $player['id'] !!}/delete">
                                                {!! csrf_field() !!}
                                                <button type="submit" class="btn btn-sm btn-outline-danger"
                                                        data-undo="Joueur supprimé.">Supprimer</button>
                                            </form>
                                        </div>
                                    @elseif (!empty($player['user_id']) && (int)$player['user_id'] === (int)current_user_id() && feature_enabled('member_cards'))
                                        <a href="/spaces/{!! $currentSpace['id'] !!}/players/{!! $player['id'] !!}/card"
                                           class="btn btn-sm btn-outline" title="Ma carte de membre">🪪 Ma carte</a>
                                    @elseif (empty($player['user_id']) && !$isLinked)
                                        <form class="d-inline" method="POST" action="/spaces/{!! $currentSpace['id'] !!}/players/{!! $player['id'] !!}/link">
                                            {!! csrf_field() !!}
                                            <button type="submit" class="btn btn-sm btn-outline-warning"
                                                    data-confirm="Vous raccorder au joueur « {{ $player['name'] }} » ? Cette action est irréversible sans intervention d'un gestionnaire.">🔗 Me raccorder</button>
                                        </form>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endif
@endsection
