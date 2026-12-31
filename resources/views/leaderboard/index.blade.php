@extends('layouts.main')

@section('content')
<div class="page-header">
    <h1>🏆 Leaderboard global</h1>
    <div class="d-flex gap-1 flex-wrap">
        @include('partials.export_buttons', ['url' => '/leaderboard/export', 'query' => array_filter(['period' => $period ?? 'all', 'from' => $customFrom ?? '', 'to' => $customTo ?? '']), 'size' => 'btn-sm'])
    </div>
</div>

@php
    $period     = $period ?? 'all';
    $customFrom = $customFrom ?? '';
    $customTo   = $customTo   ?? '';
    $presets = [
        'all' => 'Tout',
        '7d'  => '7 jours',
        '30d' => '30 jours',
        '3m'  => '3 mois',
        '6m'  => '6 mois',
        '1y'  => '1 an',
        'custom' => 'Personnalisé',
    ];
@endphp
<div class="card mb-2">
    <div class="card-body" style="padding:0.8rem 1rem;">
        <form method="GET" action="/leaderboard" id="period-form">
            <div class="d-flex align-center gap-1 flex-wrap">
                <span class="text-muted text-small" style="margin-right:0.25rem;">Période :</span>
                @foreach ($presets as $key => $label)
                    @if ($key === 'custom')
                        <button type="button"
                                class="btn btn-sm {!! $period === 'custom' ? 'btn-primary' : 'btn-outline' !!}"
                                onclick="document.getElementById('custom-range').style.display='flex';
                                         document.getElementById('period-input').value='custom';">
                            {!! $label !!}
                        </button>
                    @else
                        <a href="/leaderboard?period={!! $key !!}"
                           class="btn btn-sm {!! $period === $key ? 'btn-primary' : 'btn-outline' !!}">
                            {!! $label !!}
                        </a>
                    @endif
                @endforeach
            </div>
            <input type="hidden" id="period-input" name="period" value="custom">
            <div id="custom-range"
                 style="display:{!! $period === 'custom' ? 'flex' : 'none' !!};align-items:center;gap:0.5rem;margin-top:0.75rem;flex-wrap:wrap;">
                <label for="date-from" class="text-small text-muted" style="white-space:nowrap;">Du</label>
                <input type="date" name="from" id="date-from" class="form-control w-auto"
                       value="{{ $customFrom }}">
                <label for="date-to" class="text-small text-muted" style="white-space:nowrap;">au</label>
                <input type="date" name="to" id="date-to" class="form-control w-auto"
                       value="{{ $customTo }}">
                <button type="submit" class="btn btn-primary btn-sm">Appliquer</button>
            </div>
        </form>
    </div>
</div>

<div class="card mb-2">
    <div class="card-body" style="padding:0.6rem 1rem;">
        <span class="text-muted text-small">
            Pour figurer dans ce classement, un joueur doit avoir au moins
            <strong>{!! (int) ($criteria['min_rounds_played'] ?? 5) !!}</strong> manches jouées
            et une activité sur
            <strong>{!! (int) ($criteria['min_spaces_played'] ?? 2) !!}</strong> espace(s) distinct(s)
            @if ($period !== 'all')
                sur la période sélectionnée.
            @endif
        </span>
    </div>
</div>

<div class="card">
    <div class="card-body">
        @if (empty($leaderboard))
            <p class="text-muted text-center">Aucune donnée disponible pour le moment.</p>
        @else
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col">#</th>
                            <th scope="col">Joueur</th>
                            <th scope="col" class="text-right">Taux global</th>
                            <th scope="col" class="text-right">Manches gagnées</th>
                            <th scope="col" class="text-right">Manches jouées</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($leaderboard as $row)
                        @php $displayRank = (int) $row['display_rank']; @endphp
                        <tr>
                            <td>
                                @if ($displayRank === 1)🥇
                                @elseif ($displayRank === 2)🥈
                                @elseif ($displayRank === 3)🥉
                                @else{!! $displayRank !!}
                                @endif
                            </td>
                            <td class="font-bold">
                                @if (!empty($row['avatar']))
                                    <img src="{{ $row['avatar'] }}" alt="" style="width:24px;height:24px;border-radius:50%;object-fit:cover;vertical-align:middle;margin-right:0.4rem;">
                                @else
                                    <span class="navbar-avatar navbar-avatar-placeholder" style="width:24px;height:24px;font-size:0.75rem;vertical-align:middle;margin-right:0.4rem;">{!! strtoupper(substr($row['username'], 0, 1)) !!}</span>
                                @endif
                                <a href="/profile/{!! urlencode($row['username']) !!}">{{ $row['username'] }}</a>
                            </td>
                            <td class="text-right">{!! number_format((float) $row['win_rate'], 2, '.', '') !!}%</td>
                            <td class="text-right">{!! (int) $row['rounds_won'] !!}</td>
                            <td class="text-right">{!! (int) $row['rounds_played'] !!}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            @include('partials.pagination', ['pagination' => $pagination, 'path' => '/leaderboard', 'query' => $paginationQuery])
        @endif
    </div>
</div>
@endsection
