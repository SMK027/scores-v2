@extends('exports.layout', ['title' => $game['game_type_name']])

@section('content')
@php
    $statusLabels = ['pending' => 'En attente', 'in_progress' => 'En cours', 'paused' => 'En pause', 'completed' => 'Terminée'];
    $fmt = static fn ($v): string => $v === null ? '—' : rtrim(rtrim(number_format((float) $v, 2, ',', ' '), '0'), ',');
@endphp
<h1>{{ $game['game_type_name'] }}</h1>
<p class="meta muted">
    {{ $space['name'] }} — partie n° {{ (int) $game['id'] }} —
    {{ $statusLabels[$game['status']] ?? $game['status'] }}
    @if ($game['started_at']) — commencée le {{ date('d/m/Y à H:i', strtotime((string) $game['started_at'])) }}@endif
    @if ($game['ended_at']) — terminée le {{ date('d/m/Y à H:i', strtotime((string) $game['ended_at'])) }}@endif
</p>

<h2>Classement</h2>
<table>
    <thead><tr><th class="num">Rang</th><th>Joueur</th><th class="num">Total</th></tr></thead>
    <tbody>
        @foreach ($players as $player)
            <tr class="{{ $game['status'] === 'completed' && (int) $player['is_winner'] === 1 ? 'winner' : '' }}">
                <td class="num">{{ $player['rank'] ?? '—' }}</td>
                <td>{{ $player['player_name'] }}</td>
                <td class="num">{{ $fmt($player['total_score']) }}</td>
            </tr>
        @endforeach
    </tbody>
</table>

<h2>Manches ({{ count($rounds) }})</h2>
@if (count($rounds) === 0)
    <p class="muted">Aucune manche.</p>
@else
    <table>
        <thead>
            <tr>
                <th>Manche</th>
                @foreach ($players as $player)<th class="num">{{ $player['player_name'] }}</th>@endforeach
            </tr>
        </thead>
        <tbody>
            @foreach ($rounds as $round)
                <tr>
                    <td>{{ $round['round_number'] }}@if ($round['status'] !== 'completed') <span class="muted">(en cours)</span>@endif</td>
                    @foreach ($players as $player)
                        <td class="num">{{ $fmt($scores[$round['id']][$player['player_id']]['score'] ?? null) }}</td>
                    @endforeach
                </tr>
            @endforeach
        </tbody>
    </table>
@endif

@if (!empty($game['notes']))
    <h2>Notes</h2>
    <p>{!! nl2br(e($game['notes'])) !!}</p>
@endif
@endsection
