@extends('layouts.main')

@section('content')
@php $sid = (int) $season['id']; $spaceId = (int) $currentSpace['id']; @endphp
<div class="page-header">
    <h1>🗓️ {{ $season['name'] }}</h1>
    <div class="d-flex gap-1 flex-wrap">
        <a href="/spaces/{!! $spaceId !!}/seasons" class="btn btn-outline">← Saisons</a>
        <a href="/spaces/{!! $spaceId !!}/stats?season={!! $sid !!}" class="btn btn-outline">📊 Statistiques</a>
        <a href="/spaces/{!! $spaceId !!}/records?season={!! $sid !!}" class="btn btn-outline">🥇 Records</a>
        @include('partials.export_buttons', ['url' => '/spaces/' . (int) $spaceId . '/ranking/export', 'query' => ['season' => (int) $sid]])
        @if ($canManage)
            <a href="/spaces/{!! $spaceId !!}/seasons/{!! $sid !!}/edit" class="btn btn-outline">Modifier</a>
            <form method="POST" action="/spaces/{!! $spaceId !!}/seasons/{!! $sid !!}/delete" class="d-inline">
                {!! csrf_field() !!}
                <button type="submit" class="btn btn-outline-danger" data-confirm="Supprimer cette saison ? Les parties ne sont pas touchées.">Supprimer</button>
            </form>
        @endif
    </div>
</div>

<p class="text-muted">Du {{ format_date($season['starts_on'], 'd/m/Y') }} au {{ format_date($season['ends_on'], 'd/m/Y') }} (manches terminées pendant ces jours).</p>

<div class="card">
    <div class="card-header"><h3>Classement</h3></div>
    <div class="card-body">
        @if (empty($standings))
            <p class="text-muted text-center">Aucune manche terminée pendant cette saison.</p>
        @else
            <div class="table-responsive" data-table-toolbar="on" data-table-filter-label="Rechercher un joueur">
                <table class="table table-mobile-cards">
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
                        @foreach ($standings as $i => $row)
                            <tr>
                                <td data-label="#">{{ $i + 1 }}</td>
                                <td data-label="Joueur" class="font-bold">{{ $row['name'] }}</td>
                                <td data-label="Manches gagnées" class="text-right">{{ $row['rounds_won'] }}</td>
                                <td data-label="Manches jouées" class="text-right">{{ $row['rounds_played'] }}</td>
                                <td data-label="Taux" class="text-right">{{ $row['win_rate'] }} %</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@endsection
