@extends('layouts.main')

@section('content')
<div class="page-header">
    <h1>🕹️ Jeux en ligne</h1>
    @if (feature_enabled('lobbies'))
    <a href="/spaces/{!! $currentSpace['id'] !!}/lobbies" class="btn btn-outline btn-sm">🏠 Salons de jeu</a>
    @endif
</div>

@php
// Vérifier si le joueur a une partie active
$hasActive = false;
foreach ($sessions as $s) {
    if (in_array($s['status'], ['waiting', 'in_progress', 'paused'])) {
        $playerIds = $s['player_user_ids'] ? array_map('intval', explode(',', $s['player_user_ids'])) : [];
        if (in_array($currentUserId, $playerIds, true)) {
            $hasActive = true;
            break;
        }
    }
}
@endphp

<!-- Catalogue des jeux -->
<div class="card-grid" style="margin-bottom:2rem;">
    @foreach ($games as $key => $game)
    <div class="card">
        <div class="card-body text-center-i">
            <div style="font-size:2.5rem;margin-bottom:.5rem;">{!! $game['icon'] !!}</div>
            <h3 style="margin:0 0 .5rem;">{{ $game['name'] }}</h3>
            <p class="text-muted text-small">{{ $game['description'] }}</p>
            <p class="text-small text-muted">{!! $game['min_players'] !!}–{!! $game['max_players'] !!} joueurs</p>
            @if ($hasActive)
                <p class="text-small text-danger" style="margin-top:.75rem;">Vous avez déjà une partie en cours.</p>
            @else
            <form method="POST" action="/spaces/{!! $currentSpace['id'] !!}/play/create" style="margin-top:.75rem;">
                {!! csrf_field() !!}
                <input type="hidden" name="game_key" value="{!! $key !!}">
                @if ($game['min_players'] !== $game['max_players'])
                    <div style="margin-bottom:.5rem;">
                        <label for="f-max_players" class="text-small">Nombre de joueurs :</label>
                        <select id="f-max_players" name="max_players" style="padding:.25rem .5rem;border-radius:4px;border:1px solid var(--border,#e5e7eb);">
                            @for ($p = $game['min_players']; $p <= $game['max_players']; $p++)
                                <option value="{!! $p !!}"{!! $p === 2 ? ' selected' : '' !!}>{!! $p === 1 ? 'Solo' : "$p joueurs" !!}</option>
                            @endfor
                        </select>
                    </div>
                @else
                    <input type="hidden" name="max_players" value="{!! $game['max_players'] !!}">
                @endif
                @if ($key === 'morpion')
                    <div style="margin-bottom:.5rem;">
                        <label for="f-grid_size" class="text-small">Taille de grille :</label>
                        <select id="f-grid_size" name="grid_size" class="morpion-grid-select" style="padding:.25rem .5rem;border-radius:4px;border:1px solid var(--border,#e5e7eb);">
                            @foreach (\App\Models\InteractiveGameSession::MORPION_GRIDS as $sz => $info)
                                <option value="{!! $sz !!}" data-aligns="{{ json_encode($info['aligns']) }}"{!! $sz === 3 ? ' selected' : '' !!}>{{ $info['label'] }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="morpion-align-row" style="margin-bottom:.5rem;display:none;">
                        <label for="f-align_count" class="text-small">Alignement pour gagner :</label>
                        <select id="f-align_count" name="align_count" class="morpion-align-select" style="padding:.25rem .5rem;border-radius:4px;border:1px solid var(--border,#e5e7eb);"></select>
                    </div>
                @endif
                <button type="submit" class="btn btn-primary btn-sm">Créer une partie</button>
            </form>
            <form class="mt-half" method="POST" action="/spaces/{!! $currentSpace['id'] !!}/play/create">
                {!! csrf_field() !!}
                <input type="hidden" name="game_key" value="{!! $key !!}">
                <input type="hidden" name="max_players" value="2">
                <input type="hidden" name="vs_bot" value="1">
                @if ($key === 'morpion')
                <input type="hidden" name="grid_size" class="bot-grid-size" value="3">
                <input type="hidden" name="align_count" class="bot-align-count" value="3">
                @endif
                <div style="display:flex;align-items:center;justify-content:center;gap:.5rem;margin-bottom:.5rem;">
                    <label for="f-bot_difficulty" class="text-small">Difficulté :</label>
                    <select id="f-bot_difficulty" name="bot_difficulty" style="padding:.25rem .5rem;border-radius:4px;border:1px solid var(--border,#e5e7eb);font-size:.85rem;">
                        <option value="easy">🟢 Facile</option>
                        <option value="medium" selected>🟡 Moyen</option>
                        <option value="hard">🔴 Difficile</option>
                    </select>
                </div>
                <button type="submit" class="btn btn-outline btn-sm">🤖 vs Robot</button>
            </form>
            @endif
        </div>
    </div>
    @endforeach
</div>

<!-- Sessions actives -->
<div class="card">
    <div class="card-header">
        <h3>📋 Parties en cours</h3>
    </div>
    <div class="card-body">
        @php
        $activeSessions = array_filter($sessions, fn($s) => in_array($s['status'], ['waiting', 'in_progress', 'paused']));
        
@endphp
        @if (empty($activeSessions))
            <p class="text-muted">Aucune partie active pour le moment. Créez-en une !</p>
        @else
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col">Jeu</th>
                            <th scope="col">Joueurs</th>
                            <th scope="col">Statut</th>
                            <th scope="col">Date</th>
                            <th scope="col"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @php
 foreach ($activeSessions as $s):
                            $playerIds = $s['player_user_ids'] ? array_map('intval', explode(',', $s['player_user_ids'])) : [];
                            $isInGame = in_array($currentUserId, $playerIds, true);
                            $isCreator = ((int)$s['created_by'] === $currentUserId);
                        
@endphp
                        <tr>
                            <td>
                                {!! \App\Models\InteractiveGameSession::GAMES[$s['game_key']]['icon'] ?? '' !!}
                                {{ \App\Models\InteractiveGameSession::GAMES[$s['game_key']]['name'] ?? $s['game_key'] }}
                            </td>
                            <td>
                                {{ $s['player_names'] ?? '' }}
                                <span class="text-muted text-small">({!! (int)$s['player_count'] !!}/{!! (int)$s['max_players'] !!})</span>
                            </td>
                            <td>
                                @if ($s['status'] === 'waiting')
                                    <span class="badge badge-warning">En attente</span>
                                @elseif ($s['status'] === 'paused')
                                    <span class="badge badge-secondary">⏸ En pause</span>
                                @else
                                    <span class="badge badge-success">En cours</span>
                                @endif
                            </td>
                            <td>{!! date('d/m/Y H:i', strtotime($s['created_at'])) !!}</td>
                            <td>
                                @if ($s['status'] === 'waiting' && !$isInGame && !$hasActive)
                                    <form class="d-inline" method="POST" action="/spaces/{!! $currentSpace['id'] !!}/play/{!! $s['id'] !!}/join">
                                        {!! csrf_field() !!}
                                        <button type="submit" class="btn btn-success btn-sm">Rejoindre</button>
                                    </form>
                                @elseif ($isInGame)
                                    <a href="/spaces/{!! $currentSpace['id'] !!}/play/{!! $s['id'] !!}" class="btn btn-outline btn-sm">Voir</a>
                                @endif
                                @if ($isCreator && $s['status'] === 'in_progress')
                                    <form class="d-inline" method="POST" action="/spaces/{!! $currentSpace['id'] !!}/play/{!! $s['id'] !!}/pause">
                                        {!! csrf_field() !!}
                                        <button type="submit" class="btn btn-outline btn-sm" data-confirm="Mettre en pause ?">⏸ Pause</button>
                                    </form>
                                @endif
                                @if ($isCreator && $s['status'] === 'paused')
                                    <form class="d-inline" method="POST" action="/spaces/{!! $currentSpace['id'] !!}/play/{!! $s['id'] !!}/resume">
                                        {!! csrf_field() !!}
                                        <button type="submit" class="btn btn-success btn-sm">▶ Reprendre</button>
                                    </form>
                                @endif
                                @if ($isCreator && in_array($s['status'], ['waiting', 'in_progress', 'paused']))
                                    <form class="d-inline" method="POST" action="/spaces/{!! $currentSpace['id'] !!}/play/{!! $s['id'] !!}/cancel">
                                        {!! csrf_field() !!}
                                        <button type="submit" class="btn btn-outline-danger btn-sm" data-confirm="Supprimer cette partie ?">🗑️ Supprimer</button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>

<!-- Historique -->
@php
$completedSessions = array_filter($sessions, fn($s) => in_array($s['status'], ['completed', 'cancelled']));
@endphp
@if (!empty($completedSessions))
<div class="card" style="margin-top:1.5rem;">
    <div class="card-header">
        <h3>📜 Historique</h3>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col">Jeu</th>
                        <th scope="col">Joueurs</th>
                        <th scope="col">Résultat</th>
                        <th scope="col">Date</th>
                        <th scope="col"></th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($completedSessions as $s)
                    <tr>
                        <td>
                            {!! \App\Models\InteractiveGameSession::GAMES[$s['game_key']]['icon'] ?? '' !!}
                            {{ \App\Models\InteractiveGameSession::GAMES[$s['game_key']]['name'] ?? $s['game_key'] }}
                        </td>
                        <td>{{ $s['player_names'] ?? '—' }}</td>
                        <td>
                            @if ($s['status'] === 'cancelled')
                                <span class="badge badge-secondary">Annulée</span>
                            @elseif ($s['winner_id'])
                                <span class="badge badge-success">
                                    🏆 {{ $s['winner_name'] ?? '?' }}
                                </span>
                            @else
                                <span class="badge badge-secondary">Égalité</span>
                            @endif
                        </td>
                        <td>{!! date('d/m/Y H:i', strtotime($s['created_at'])) !!}</td>
                        <td>
                            <a href="/spaces/{!! $currentSpace['id'] !!}/play/{!! $s['id'] !!}" class="btn btn-outline btn-sm">Voir</a>
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endif

<script>
document.querySelectorAll('.morpion-grid-select').forEach(function(gridSelect) {
    const form = gridSelect.closest('form');
    const alignRow = form.querySelector('.morpion-align-row');
    const alignSelect = form.querySelector('.morpion-align-select');
    if (!alignRow || !alignSelect) return;

    function updateAlignOptions() {
        const selected = gridSelect.options[gridSelect.selectedIndex];
        const aligns = JSON.parse(selected.dataset.aligns || '[]');
        alignSelect.innerHTML = '';
        aligns.forEach(function(a) {
            const opt = document.createElement('option');
            opt.value = a;
            opt.textContent = a + ' symboles';
            alignSelect.appendChild(opt);
        });
        if (aligns.length > 1) {
            alignRow.style.display = '';
        } else {
            alignRow.style.display = 'none';
        }
        syncBotHiddenInputs();
    }

    gridSelect.addEventListener('change', updateAlignOptions);
    alignSelect.addEventListener('change', syncBotHiddenInputs);
    updateAlignOptions();
});

function syncBotHiddenInputs() {
    var gridSelect = document.querySelector('.morpion-grid-select');
    var alignSelect = document.querySelector('.morpion-align-select');
    if (!gridSelect || !alignSelect) return;
    document.querySelectorAll('.bot-grid-size').forEach(function(el) { el.value = gridSelect.value; });
    document.querySelectorAll('.bot-align-count').forEach(function(el) { el.value = alignSelect.value; });
}
</script>
@endsection
