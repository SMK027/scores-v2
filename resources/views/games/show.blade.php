@extends('layouts.main')

@section('content')
@php
// Permissions : pour les parties de compétition, seul le staff global peut agir
$isCompetitionGame = $isCompetitionGame ?? false;
$isGlobalStaff = $isGlobalStaff ?? false;
$canManageGame = $isCompetitionGame ? $isGlobalStaff : in_array($spaceRole, ['admin', 'manager', 'member']);
$canDeleteGame = $isCompetitionGame ? $isGlobalStaff : in_array($spaceRole, ['admin', 'manager']);
$canReopenGame = $isCompetitionGame ? $isGlobalStaff : in_array($spaceRole, ['admin', 'manager']);
@endphp
<div class="page-header">
    <div>
        <h1>
            {{ $game['game_type_name'] }}
            <span class="badge {!! game_status_class($game['status']) !!}" style="font-size:0.6em;vertical-align:middle;">
                {!! game_status_label($game['status']) !!}
            </span>
        </h1>
        <p class="text-muted text-small">
            Créée {!! time_ago($game['created_at']) !!} par {{ $game['creator_name'] ?? 'Inconnu' }}
        </p>
    </div>
    <div class="d-flex gap-1 flex-wrap">
        <a href="/spaces/{!! $currentSpace['id'] !!}/games" class="btn btn-outline btn-sm">← Retour</a>
        @include('partials.export_buttons', ['url' => '/spaces/' . (int) $currentSpace['id'] . '/games/' . (int) $game['id'] . '/export', 'size' => 'btn-sm'])
        @if ($canManageGame)
            @if ($game['status'] !== 'completed')
                <a href="/spaces/{!! $currentSpace['id'] !!}/games/{!! $game['id'] !!}/edit" class="btn btn-sm btn-outline">Modifier</a>
            @endif
        @endif
    </div>
</div>

<!-- Gestion du statut -->
@if ($canManageGame)
<div class="card mb-3">
    <div class="card-body d-flex gap-1 flex-wrap align-center">
        <strong class="text-small">Statut :</strong>
        @php
        $transitions = [
            'pending'     => [['in_progress', 'Démarrer', 'btn-success']],
            'in_progress' => [['paused', 'Pause', 'btn-warning'], ['completed', 'Terminer', 'btn-success']],
            'paused'      => [['in_progress', 'Reprendre', 'btn-success'], ['completed', 'Terminer', 'btn-success']],
            'completed'   => [],
        ];
        foreach ($transitions[$game['status']] ?? [] as $tr):
        
@endphp
            <form class="d-inline" method="POST" action="/spaces/{!! $currentSpace['id'] !!}/games/{!! $game['id'] !!}/status">
                {!! csrf_field() !!}
                <input type="hidden" name="status" value="{!! $tr[0] !!}">
                <button type="submit" class="btn btn-sm {!! $tr[2] !!}" data-confirm="Changer le statut ?">{!! $tr[1] !!}</button>
            </form>
        @endforeach
        @if ($game['status'] === 'completed')
            <span class="text-success">✓ Partie terminée</span>
            @if ($canReopenGame)
                <form class="d-inline" method="POST" action="/spaces/{!! $currentSpace['id'] !!}/games/{!! $game['id'] !!}/reopen">
                    {!! csrf_field() !!}
                    <button type="submit" class="btn btn-sm btn-warning" data-confirm="Rouvrir cette partie terminée ?">Rouvrir</button>
                </form>
            @endif
        @endif
    </div>
</div>
@endif

<!-- Notes -->
@if (!empty($game['notes']))
<div class="card mb-3">
    <div class="card-header"><h3>Notes</h3></div>
    <div class="card-body">
        <p>{!! nl2br(e($game['notes'])) !!}</p>
    </div>
</div>
@endif

<!-- Durée de la partie -->
@if (!empty($rounds))
<div class="card mb-3">
    <div class="card-header"><h3>⏱ Durée de la partie</h3></div>
    <div class="card-body">
        <div class="d-flex gap-2 flex-wrap fs-lg">
            <div>
                <strong>Temps de jeu effectif :</strong>
                <span style="color:var(--primary);font-weight:bold;">{!! format_duration($totalPlaySeconds) !!}</span>
            </div>
        </div>
    </div>
</div>
@endif

<!-- Classement / Joueurs -->
<div class="card mb-3">
    <div class="card-header">
        <h3>Joueurs & Classement</h3>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col">#</th>
                        <th scope="col">Joueur</th>
                        <th scope="col" class="text-right">
                            @if ($game['win_condition'] === 'ranking')
                                Total positions
                            @elseif ($game['win_condition'] === 'win_loss')
                                Victoires
                            @else
                                Score total
                            @endif
                        </th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($gamePlayers as $gp)
                        <tr {!! ($gp['rank'] === 1 && $game['status'] === 'completed') ? 'style="background:var(--warning-light,#fff9e6);font-weight:bold;"' : '' !!}>
                            <td>
                                @if ($gp['rank'])
                                    @if ($gp['rank'] === 1 && $game['status'] === 'completed')
                                        🏆 {!! $gp['rank'] !!}
                                    @else
                                        {!! $gp['rank'] !!}
                                    @endif
                                @else
                                    -
                                @endif
                            </td>
                            <td>{{ $gp['player_name'] }}</td>
                            <td class="text-right">
                                @if ($game['win_condition'] === 'win_loss')
                                    {!! (int)($gp['total_score'] ?? 0) !!} victoire{!! ((int)($gp['total_score'] ?? 0) > 1) ? 's' : '' !!}
                                @else
                                    {!! $gp['total_score'] ?? '-' !!}
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Manches -->
<div class="card mb-3">
    <div class="card-header d-flex justify-between align-center">
        <h3>Manches</h3>
        @if (in_array($game['status'], ['in_progress', 'paused']) && $canManageGame)
            @php $hasActiveRound = !empty(array_filter($rounds, fn($r) => $r['status'] !== 'completed')); @endphp
            @php $canCreateAvgRound = ($canDeleteGame) && !$hasActiveRound && !empty($avgRoundDuration); @endphp
            @if ($hasActiveRound)
                <button type="button" class="btn btn-sm btn-primary" disabled title="Terminez la manche en cours avant d'en créer une nouvelle.">+ Ajouter une manche</button>
            @else
                <div class="d-flex gap-1 flex-wrap">
                    <form class="d-inline" method="POST" action="/spaces/{!! $currentSpace['id'] !!}/games/{!! $game['id'] !!}/rounds/create">
                        {!! csrf_field() !!}
                        <button type="submit" class="btn btn-sm btn-primary">+ Ajouter une manche</button>
                    </form>
                    @if ($canCreateAvgRound)
                        <form class="d-inline" method="POST" action="/spaces/{!! $currentSpace['id'] !!}/games/{!! $game['id'] !!}/rounds/create-avg">
                            {!! csrf_field() !!}
                            <button type="submit" class="btn btn-sm btn-outline" data-confirm="Créer une manche terminée d'une durée de {!! format_duration((int) $avgRoundDuration) !!} ?" title="Crée une manche déjà terminée avec une durée égale à la moyenne du type de jeu ({!! format_duration((int) $avgRoundDuration) !!}).">+ Manche (durée moyenne&nbsp;: {!! format_duration((int) $avgRoundDuration) !!})</button>
                        </form>
                    @endif
                </div>
            @endif
        @endif
    </div>
    <div class="card-body">
        @if (empty($rounds))
            <p class="text-muted text-center">Aucune manche enregistrée.</p>
        @else
            @foreach ($rounds as $idx => $round)
                <div class="round-block mb-2" id="round-{!! (int) $round['id'] !!}" style="border:1px solid var(--gray-light);border-radius:var(--radius);padding:1rem;">
                    <div class="d-flex justify-between align-center mb-1">
                        <strong>Manche {!! $idx + 1 !!}</strong>
                        <div class="d-flex gap-1 align-center">
                            <span class="badge {!! round_status_class($round['status']) !!}" style="font-size:0.75em;">
                                {!! round_status_label($round['status']) !!}
                            </span>
                            @if ($round['status'] !== 'completed' && $canManageGame)
                                @if ($round['status'] === 'in_progress')
                                    <form class="d-inline" method="POST" action="/spaces/{!! $currentSpace['id'] !!}/games/{!! $game['id'] !!}/rounds/{!! $round['id'] !!}/status">
                                        {!! csrf_field() !!}
                                        <input type="hidden" name="status" value="paused">
                                        <button type="submit" class="btn btn-sm btn-warning" data-confirm="Mettre cette manche en pause ?" title="Pause" aria-label="Pause">⏸</button>
                                    </form>
                                @elseif ($round['status'] === 'paused')
                                    <form class="d-inline" method="POST" action="/spaces/{!! $currentSpace['id'] !!}/games/{!! $game['id'] !!}/rounds/{!! $round['id'] !!}/status">
                                        {!! csrf_field() !!}
                                        <input type="hidden" name="status" value="in_progress">
                                        <button type="submit" class="btn btn-sm btn-success" data-confirm="Reprendre cette manche ?" title="Reprendre" aria-label="Reprendre">▶</button>
                                    </form>
                                @endif
                                <form class="d-inline" method="POST" action="/spaces/{!! $currentSpace['id'] !!}/games/{!! $game['id'] !!}/rounds/{!! $round['id'] !!}/status">
                                    {!! csrf_field() !!}
                                    <input type="hidden" name="status" value="completed">
                                    <button type="submit" class="btn btn-sm btn-success" data-confirm="Terminer cette manche ?" title="Terminer" aria-label="Terminer">✓</button>
                                </form>
                            @endif
                            @if ($canDeleteGame)
                                <form class="d-inline" method="POST" action="/spaces/{!! $currentSpace['id'] !!}/games/{!! $game['id'] !!}/rounds/{!! $round['id'] !!}/delete">
                                    {!! csrf_field() !!}
                                    <button type="submit" class="btn btn-sm btn-outline-danger" data-undo="Manche supprimée." title="Supprimer" aria-label="Supprimer">🗑</button>
                                </form>
                            @endif
                        </div>
                    </div>

                    @if (isset($roundDurations[$round['id']]))
                        @php $dur = $roundDurations[$round['id']]; @endphp
                        <div class="text-muted text-small mb-1" style="display:flex;gap:1rem;flex-wrap:wrap;">
                            <span>⏱ Jeu : <strong>{!! format_duration($dur['play']) !!}</strong></span>
                            @if ($dur['pause'] > 0)
                                <span>⏸ Pause : {!! format_duration($dur['pause']) !!}</span>
                            @endif
                            @if (!empty($round['started_at']))
                                <span>Début : {!! format_date($round['started_at'], 'd/m/Y H:i') !!}</span>
                            @endif
                            @if (!empty($round['ended_at']))
                                <span>Fin : {!! format_date($round['ended_at'], 'd/m/Y H:i') !!}</span>
                            @endif
                        </div>
                    @endif
                    @if (!empty($round['notes']))
                        <p class="text-muted text-small mb-1">{{ $round['notes'] }}</p>
                    @endif

                    @if (!empty($roundScores[$round['id']]))
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead>
                                    <tr>
                                        <th scope="col">Joueur</th>
                                        <th scope="col" class="text-right">
                                            @if ($game['win_condition'] === 'ranking')
                                                Position
                                            @elseif ($game['win_condition'] === 'win_loss')
                                                Résultat
                                            @else
                                                Score
                                            @endif
                                        </th>
                                    </tr>
                                </thead>
                                <tbody>
                                    @foreach ($gamePlayers as $gp)
                                        @if (isset($roundScores[$round['id']][$gp['player_id']]))
                                            <tr>
                                                <td>{{ $gp['player_name'] }}</td>
                                                <td class="text-right">
                                                    @if ($game['win_condition'] === 'ranking')
                                                        {!! (int)$roundScores[$round['id']][$gp['player_id']]['score'] !!}e
                                                    @elseif ($game['win_condition'] === 'win_loss')
                                                        {!! $roundScores[$round['id']][$gp['player_id']]['score'] == 1 ? '✓ Victoire' : '✗ Défaite' !!}
                                                    @else
                                                        {!! $roundScores[$round['id']][$gp['player_id']]['score'] ?? '-' !!}
                                                    @endif
                                                </td>
                                            </tr>
                                        @endif
                                    @endforeach
                                </tbody>
                            </table>
                        </div>
                    @else
                        <p class="text-muted text-small">Aucun score enregistré.</p>
                    @endif

                    @php
                        $canEditScores = $round['status'] !== 'completed' && $canManageGame;
                        $canCorrectScores = $round['status'] === 'completed' && $canDeleteGame;
                    
@endphp

                    @if ($canEditScores)
                        @if ($game['win_condition'] === 'ranking')
                            <p class="text-muted text-small mb-1"><em>Saisissez la position finale de chaque joueur (1 = 1ère place, 2 = 2ème place, etc.)</em></p>
                        @elseif ($game['win_condition'] === 'win_loss')
                            <p class="text-muted text-small mb-1"><em>Cochez le(s) gagnant(s) de cette manche</em></p>
                        @endif
                        <form method="POST" action="/spaces/{!! $currentSpace['id'] !!}/games/{!! $game['id'] !!}/rounds/{!! $round['id'] !!}/scores" class="score-form score-entry">
                            {!! csrf_field() !!}
                            <div class="d-flex gap-1 flex-wrap align-center mt-1">
                                @if ($game['win_condition'] === 'ranking')
                                    @foreach ($gamePlayers as $gp)
                                        <div style="display:flex;flex-direction:column;min-width:100px;">
                                            <label class="text-small">{{ $gp['player_name'] }}</label>
                                            <input type="number" name="scores[{!! $gp['player_id'] !!}]" class="form-control form-control-sm"
                                                   min="1" step="1" placeholder="Position" inputmode="numeric" enterkeyhint="next" data-score-input
                                                   data-total="{!! (float) ($gp['total_score'] ?? 0) !!}" data-saved="{!! (float) ($roundScores[$round['id']][$gp['player_id']]['score'] ?? 0) !!}"
                                                   value="{!! $roundScores[$round['id']][$gp['player_id']]['score'] ?? '' !!}">
                                            <small class="score-live-total text-muted" aria-live="polite"></small>
                                        </div>
                                    @endforeach
                                @elseif ($game['win_condition'] === 'win_loss')
                                    @foreach ($gamePlayers as $gp)
                                        <div style="display:flex;align-items:center;gap:0.5rem;min-width:150px;">
                                            <input type="checkbox" name="scores[{!! $gp['player_id'] !!}]" value="1" id="win_{!! $round['id'] !!}_{!! $gp['player_id'] !!}"
                                                   {!! (isset($roundScores[$round['id']][$gp['player_id']]) && $roundScores[$round['id']][$gp['player_id']]['score'] == 1) ? 'checked' : '' !!}>
                                            <label for="win_{!! $round['id'] !!}_{!! $gp['player_id'] !!}" class="text-small" style="margin:0;cursor:pointer;">{{ $gp['player_name'] }}</label>
                                        </div>
                                    @endforeach
                                @else
                                    @foreach ($gamePlayers as $gp)
                                        <div style="display:flex;flex-direction:column;min-width:100px;">
                                            <label class="text-small">{{ $gp['player_name'] }}</label>
                                            <div class="score-input-row">
                                                <input type="number" name="scores[{!! $gp['player_id'] !!}]" class="form-control form-control-sm"
                                                       step="0.01" placeholder="Score" inputmode="decimal" enterkeyhint="next" data-score-input
                                                       data-total="{!! (float) ($gp['total_score'] ?? 0) !!}" data-saved="{!! (float) ($roundScores[$round['id']][$gp['player_id']]['score'] ?? 0) !!}"
                                                       value="{!! $roundScores[$round['id']][$gp['player_id']]['score'] ?? '' !!}">
                                                <button type="button" class="btn btn-sm btn-outline score-negate" aria-label="Changer le signe du score de {{ $gp['player_name'] }}" title="Changer le signe">±</button>
                                            </div>
                                            <small class="score-live-total text-muted" aria-live="polite"></small>
                                        </div>
                                    @endforeach
                                @endif
                                <div class="score-actions">
                                    <button type="submit" class="btn btn-sm btn-primary">Enregistrer</button>
                                    @if ($game['status'] !== 'completed')
                                        <button type="submit" name="next_round" value="1" class="btn btn-sm btn-outline">Enregistrer + manche suivante</button>
                                    @endif
                                </div>
                            </div>
                        </form>
                    @elseif ($canCorrectScores)
                        <button type="button" class="btn btn-sm btn-outline mt-1" onclick="this.style.display='none';this.nextElementSibling.style.display='block';" title="Corriger les scores" aria-label="Corriger les scores">
                            ✏️
                        </button>
                        <div style="display:none;">
                            @if ($game['win_condition'] === 'ranking')
                                <p class="text-muted text-small mb-1"><em>Corrigez la position finale de chaque joueur</em></p>
                            @elseif ($game['win_condition'] === 'win_loss')
                                <p class="text-muted text-small mb-1"><em>Corrigez le(s) gagnant(s) de cette manche</em></p>
                            @else
                                <p class="text-muted text-small mb-1"><em>Corrigez les scores de cette manche</em></p>
                            @endif
                            <form method="POST" action="/spaces/{!! $currentSpace['id'] !!}/games/{!! $game['id'] !!}/rounds/{!! $round['id'] !!}/scores" class="score-form">
                                {!! csrf_field() !!}
                                <div class="d-flex gap-1 flex-wrap align-center mt-1">
                                    @if ($game['win_condition'] === 'ranking')
                                        @foreach ($gamePlayers as $gp)
                                            <div style="display:flex;flex-direction:column;min-width:100px;">
                                                <label class="text-small">{{ $gp['player_name'] }}</label>
                                                <input type="number" name="scores[{!! $gp['player_id'] !!}]" class="form-control form-control-sm"
                                                       min="1" step="1" placeholder="Position"
                                                       value="{!! $roundScores[$round['id']][$gp['player_id']]['score'] ?? '' !!}">
                                            </div>
                                        @endforeach
                                    @elseif ($game['win_condition'] === 'win_loss')
                                        @foreach ($gamePlayers as $gp)
                                            <div style="display:flex;align-items:center;gap:0.5rem;min-width:150px;">
                                                <input type="checkbox" name="scores[{!! $gp['player_id'] !!}]" value="1" id="edit_win_{!! $round['id'] !!}_{!! $gp['player_id'] !!}"
                                                       {!! (isset($roundScores[$round['id']][$gp['player_id']]) && $roundScores[$round['id']][$gp['player_id']]['score'] == 1) ? 'checked' : '' !!}>
                                                <label for="edit_win_{!! $round['id'] !!}_{!! $gp['player_id'] !!}" class="text-small" style="margin:0;cursor:pointer;">{{ $gp['player_name'] }}</label>
                                            </div>
                                        @endforeach
                                    @else
                                        @foreach ($gamePlayers as $gp)
                                            <div style="display:flex;flex-direction:column;min-width:100px;">
                                                <label class="text-small">{{ $gp['player_name'] }}</label>
                                                <input type="number" name="scores[{!! $gp['player_id'] !!}]" class="form-control form-control-sm"
                                                       step="0.01" placeholder="Score"
                                                       value="{!! $roundScores[$round['id']][$gp['player_id']]['score'] ?? '' !!}">
                                            </div>
                                        @endforeach
                                    @endif
                                    <button type="submit" class="btn btn-sm btn-warning" style="align-self:flex-end;">Corriger</button>
                                </div>
                            </form>
                        </div>
                    @endif
                </div>
            @endforeach
        @endif
    </div>
</div>

<!-- Commentaires -->
<div class="card mb-3">
    <div class="card-header"><h3>Commentaires ({!! count($comments) !!})</h3></div>
    <div class="card-body">
        @if (empty($comments))
            <p class="text-muted text-center">Aucun commentaire.</p>
        @else
            @foreach ($comments as $comment)
                <div class="comment mb-2" style="display:flex;gap:0.75rem;padding:0.75rem 0;border-bottom:1px solid var(--gray-light);">
                    <div class="avatar" style="width:36px;height:36px;border-radius:50%;overflow:hidden;background:var(--gray-light);flex-shrink:0;">
                        @if (!empty($comment['avatar']))
                            <img src="{{ $comment['avatar'] }}" alt="" style="width:100%;height:100%;object-fit:cover;">
                        @else
                            <div style="width:100%;height:100%;display:flex;align-items:center;justify-content:center;font-size:0.8rem;color:var(--gray);">
                                {!! strtoupper(substr($comment['username'], 0, 1)) !!}
                            </div>
                        @endif
                    </div>
                    <div class="flex-1">
                        <div class="d-flex justify-between align-center">
                            <strong class="text-small">{{ $comment['username'] }}</strong>
                            <div class="d-flex gap-1 align-center">
                                <span class="text-muted text-small">{!! time_ago($comment['created_at']) !!}</span>
                                @if ($comment['user_id'] == current_user_id() || in_array($spaceRole, ['admin', 'manager']))
                                    <form class="d-inline" method="POST" action="/spaces/{!! $currentSpace['id'] !!}/games/{!! $game['id'] !!}/comments/{!! $comment['id'] !!}/delete">
                                        {!! csrf_field() !!}
                                        <button type="submit" class="btn btn-sm btn-danger" data-undo="Commentaire supprimé." aria-label="Supprimer le commentaire" title="Supprimer le commentaire" style="padding:0.1rem 0.4rem;font-size:0.7rem;">×</button>
                                    </form>
                                @endif
                            </div>
                        </div>
                        <p style="margin:0.25rem 0 0;">{!! nl2br(e($comment['content'])) !!}</p>
                    </div>
                </div>
            @endforeach
        @endif

        @if (is_authenticated() && !feature_enabled('comments'))
            <p class="text-muted text-small mt-2">L'ajout de commentaires est temporairement désactivé.</p>
        @elseif (is_authenticated())
            <form method="POST" action="/spaces/{!! $currentSpace['id'] !!}/games/{!! $game['id'] !!}/comments" class="mt-2">
                {!! csrf_field() !!}
                <div class="form-group">
                    <textarea name="content" class="form-control" rows="2" placeholder="Ajouter un commentaire..." required></textarea>
                </div>
                <button type="submit" class="btn btn-sm btn-primary">Commenter</button>
            </form>
        @endif
    </div>
</div>

<!-- Actions dangereuses -->
@if ($canDeleteGame)
<div class="card mb-3" style="border-color:var(--danger);">
    <div class="card-header" style="background:var(--danger-light,#fff0f0);"><h3 style="color:var(--danger);">Zone de danger</h3></div>
    <div class="card-body">
        <form class="d-inline" method="POST" action="/spaces/{!! $currentSpace['id'] !!}/games/{!! $game['id'] !!}/delete">
            {!! csrf_field() !!}
            <button type="submit" class="btn btn-danger" data-confirm="Supprimer définitivement cette partie et toutes ses données ?">
                Supprimer la partie
            </button>
        </form>
    </div>
</div>
@endif
@endsection
