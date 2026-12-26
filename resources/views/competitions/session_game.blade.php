@extends('layouts.competition')

@section('content')
<div class="page-header">
    <div>
        <h1>
            {{ $game['game_type_name'] }}
            @php
            $gStatus = match ($game['status']) {
                'pending'     => ['Attente', 'badge-secondary'],
                'in_progress' => ['En cours', 'badge-primary'],
                'paused'      => ['Pause', 'badge-warning'],
                'completed'   => ['Terminée', 'badge-success'],
                default       => [$game['status'], ''],
            };
            
@endphp
            <span class="badge {!! $gStatus[1] !!}" style="font-size:0.5em;vertical-align:middle;">{!! $gStatus[0] !!}</span>
        </h1>
        <p class="text-muted text-small">
            Session #{!! (int) $session['session_number'] !!} — {{ $session['referee_name'] }}
            @if ($game['notes'])
                — {{ $game['notes'] }}
            @endif
        </p>
    </div>
    <div class="d-flex gap-1">
        <a href="/competition/dashboard" class="btn btn-outline btn-sm">← Dashboard</a>
        @if ($game['status'] !== 'completed')
            <form class="d-inline" method="POST" action="/competition/games/{!! $game['id'] !!}/complete">
                {!! csrf_field() !!}
                <button class="btn btn-sm btn-success" data-confirm="Terminer cette partie ?">✓ Terminer la partie</button>
            </form>
        @endif
    </div>
</div>

<!-- Joueurs -->
<div class="card mb-3">
    <div class="card-header"><h3>Joueurs ({!! count($gamePlayers) !!})</h3></div>
    <div class="card-body">
        <div class="d-flex gap-1 flex-wrap">
            @foreach ($gamePlayers as $gp)
                <span class="badge" style="font-size:0.9em;padding:0.3rem 0.6rem;">
                    {{ $gp['player_name'] }}
                    @if ($gp['total_score'] !== null)
                        — {!! number_format((float) $gp['total_score'], 1) !!}
                    @endif
                </span>
            @endforeach
        </div>
    </div>
</div>

<!-- Manches -->
<div class="card mb-3">
    <div class="card-header d-flex justify-between align-center">
        <h3>Manches ({!! count($rounds) !!})</h3>
        @php
        $hasActiveRound = false;
        foreach ($rounds as $rCheck) {
            if (($rCheck['status'] ?? '') !== 'completed') {
                $hasActiveRound = true;
                break;
            }
        }
        
@endphp
        @if ($game['status'] !== 'completed')
            <form method="POST" action="/competition/games/{!! $game['id'] !!}/rounds/create">
                {!! csrf_field() !!}
                <button
                    class="btn btn-sm btn-primary"
                    {!! $hasActiveRound ? 'disabled' : '' !!}
                    title="{!! $hasActiveRound ? 'Terminez la manche en cours avant d\'en créer une nouvelle.' : 'Ajouter une manche' !!}"
                ><i class="bi bi-plus-circle"></i> Manche</button>
            </form>
        @endif
    </div>
    <div class="card-body">
        @if (empty($rounds))
            <p class="text-muted text-center">Aucune manche. Ajoutez-en une pour commencer la saisie des scores.</p>
        @else
            @foreach ($rounds as $round)
                @php
                $rid = $round['id'];
                $rScores = $roundScores[$rid] ?? [];
                $isCompleted = $round['status'] === 'completed';
                $isPaused = $round['status'] === 'paused';
                $dur = $roundDurations[$rid] ?? ['play' => 0, 'pause' => 0];
                
@endphp
                <div class="card mb-2" id="round-{!! (int) $rid !!}" style="border-left:3px solid {!! $isCompleted ? 'var(--success)' : ($isPaused ? 'var(--warning)' : 'var(--primary)') !!};">
                    <div class="card-body">
                        <div class="d-flex justify-between align-center mb-1">
                            <strong>Manche {!! (int) $round['round_number'] !!}</strong>
                            <div class="d-flex gap-05 align-center">
                                @if ($dur['play'] > 0)
                                    <span class="text-muted text-small">
                                        {!! gmdate('H:i:s', $dur['play']) !!}
                                    </span>
                                @endif
                                @if (!$isCompleted)
                                    @if (($round['status'] ?? '') === 'in_progress')
                                        <form class="d-inline" method="POST" action="/competition/games/{!! $game['id'] !!}/rounds/{!! $rid !!}/status">
                                            {!! csrf_field() !!}
                                            <input type="hidden" name="status" value="paused">
                                            <button type="submit" class="btn btn-sm btn-warning" data-confirm="Mettre cette manche en pause ?" title="Pause" aria-label="Pause">⏸</button>
                                        </form>
                                    @elseif (($round['status'] ?? '') === 'paused')
                                        <form class="d-inline" method="POST" action="/competition/games/{!! $game['id'] !!}/rounds/{!! $rid !!}/status">
                                            {!! csrf_field() !!}
                                            <input type="hidden" name="status" value="in_progress">
                                            <button type="submit" class="btn btn-sm btn-success" data-confirm="Reprendre cette manche ?" title="Reprendre" aria-label="Reprendre">▶</button>
                                        </form>
                                    @endif
                                @endif
                                @if ($isCompleted)
                                    <span class="badge badge-success">Terminée</span>
                                @else
                                    <span class="badge {!! ($round['status'] ?? '') === 'paused' ? 'badge-warning' : 'badge-primary' !!}">
                                        {!! ($round['status'] ?? '') === 'paused' ? 'En pause' : 'En cours' !!}
                                    </span>
                                @endif
                            </div>
                        </div>

                        <div class="mb-1">
                            <button
                                type="button"
                                class="btn btn-sm btn-outline-danger round-delete-open"
                                data-dialog-id="delete-round-modal-{!! $rid !!}"
                            >🗑 Supprimer</button>
                        </div>

                        <dialog id="delete-round-modal-{!! $rid !!}" class="round-delete-dialog" style="max-width:460px;width:calc(100% - 2rem);border:1px solid var(--gray-light);border-radius:var(--radius);padding:0;box-shadow:0 10px 30px rgba(0,0,0,0.2);">
                            <form method="dialog" style="margin:0;">
                                <div style="padding:1rem 1rem 0.5rem;display:flex;justify-content:space-between;align-items:center;gap:1rem;">
                                    <h3 style="margin:0;font-size:1.05rem;">Supprimer la manche {!! (int) $round['round_number'] !!}</h3>
                                    <button type="submit" class="btn btn-sm btn-outline" aria-label="Fermer">×</button>
                                </div>
                            </form>
                            <form method="POST" action="/competition/games/{!! $game['id'] !!}/rounds/{!! $rid !!}/delete" style="padding:0 1rem 1rem;">
                                {!! csrf_field() !!}
                                <p class="text-muted text-small mt-0">Indiquez un motif obligatoire. Cette suppression sera enregistrée dans le journal.</p>
                                <div class="form-group">
                                    <label for="delete-round-reason-{!! $rid !!}" class="form-label">Motif</label>
                                    <input
                                        type="text"
                                        id="delete-round-reason-{!! $rid !!}"
                                        name="reason"
                                        class="form-control"
                                        maxlength="255"
                                        required
                                        placeholder="Exemple : erreur de saisie ou manche créée par erreur"
                                    >
                                </div>
                                <div class="d-flex gap-1 justify-between align-center" style="margin-top:1rem;flex-wrap:wrap;">
                                    <button type="button" class="btn btn-sm btn-outline round-delete-cancel" data-dialog-id="delete-round-modal-{!! $rid !!}">Annuler</button>
                                    <button type="submit" class="btn btn-sm btn-danger">Confirmer la suppression</button>
                                </div>
                            </form>
                        </dialog>

                        @if (!$isCompleted)
                            <!-- Formulaire de saisie des scores -->
                            <form method="POST" action="/competition/games/{!! $game['id'] !!}/rounds/{!! $rid !!}/scores" class="score-entry">
                                {!! csrf_field() !!}

                                @if ($game['win_condition'] === 'win_loss')
                                    <p class="text-small text-muted mb-1">Cochez le(s) gagnant(s) :</p>
                                    <div class="d-flex gap-1 flex-wrap mb-1">
                                        @foreach ($gamePlayers as $gp)
                                            <label class="d-flex align-center gap-05" style="cursor:pointer;padding:0.25rem 0.5rem;background:var(--bg-secondary);border-radius:6px;">
                                                <input type="checkbox" name="scores[{!! $gp['player_id'] !!}]" value="1"
                                                    {!! isset($rScores[$gp['player_id']]) && (int) $rScores[$gp['player_id']]['score'] === 1 ? 'checked' : '' !!}>
                                                {{ $gp['player_name'] }}
                                            </label>
                                        @endforeach
                                    </div>
                                @else
                                    <div class="d-flex gap-1 flex-wrap mb-1">
                                        @foreach ($gamePlayers as $gp)
                                            <div class="form-group" style="min-width:100px;flex:1;">
                                                <label class="form-label text-small">{{ $gp['player_name'] }}</label>
                                                <div class="score-input-row">
                                                    <input type="number" step="any" name="scores[{!! $gp['player_id'] !!}]"
                                                           class="form-control form-control-sm" inputmode="decimal" enterkeyhint="next" data-score-input
                                                           data-total="{!! (float) ($gp['total_score'] ?? 0) !!}" data-saved="{!! (float) ($rScores[$gp['player_id']]['score'] ?? 0) !!}"
                                                           value="{!! isset($rScores[$gp['player_id']]) ? e((string) $rScores[$gp['player_id']]['score']) : '' !!}"
                                                           placeholder="Score">
                                                    <button type="button" class="btn btn-sm btn-outline score-negate" aria-label="Changer le signe du score de {{ $gp['player_name'] }}" title="Changer le signe">±</button>
                                                </div>
                                                <small class="score-live-total text-muted" aria-live="polite"></small>
                                            </div>
                                        @endforeach
                                    </div>
                                @endif

                                <div class="score-actions">
                                    <button type="submit" class="btn btn-sm btn-success">
                                        <i class="bi bi-check-circle" aria-hidden="true"></i> Valider les scores
                                    </button>
                                    <button type="submit" name="next_round" value="1" class="btn btn-sm btn-outline">
                                        Valider + manche suivante
                                    </button>
                                </div>
                            </form>
                        @else
                            <!-- Scores affichés (manche terminée) -->
                            <div class="d-flex gap-1 flex-wrap">
                                @foreach ($gamePlayers as $gp)
                                    @php
                                    $scoreVal = $rScores[$gp['player_id']]['score'] ?? null;
                                    if ($scoreVal === null) continue;

                                    // Déterminer le meilleur score
                                    $allScores = array_column($rScores, 'score');
                                    if ($game['win_condition'] === 'ranking' || $game['win_condition'] === 'lowest_score') {
                                        $bestScore = min($allScores);
                                    } else {
                                        $bestScore = max($allScores);
                                    }
                                    $isWinner = (float) $scoreVal === (float) $bestScore;
                                    
@endphp
                                    <span class="badge {!! $isWinner ? 'badge-success' : '' !!}" style="font-size:0.85em;padding:0.25rem 0.5rem;">
                                        @if ($isWinner)🏆@endif
                                        {{ $gp['player_name'] }} : {!! $scoreVal !!}
                                    </span>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </div>
            @endforeach
        @endif
    </div>
</div>

<script>
(function() {
    const openButtons = document.querySelectorAll('.round-delete-open');
    const cancelButtons = document.querySelectorAll('.round-delete-cancel');

    openButtons.forEach((button) => {
        button.addEventListener('click', () => {
            const dialogId = button.getAttribute('data-dialog-id');
            const dialog = dialogId ? document.getElementById(dialogId) : null;
            if (!dialog) {
                return;
            }

            if (typeof dialog.showModal === 'function') {
                dialog.showModal();
            } else {
                dialog.setAttribute('open', 'open');
            }

            const input = dialog.querySelector('input[name="reason"]');
            if (input) {
                window.setTimeout(() => input.focus(), 0);
            }
        });
    });

    cancelButtons.forEach((button) => {
        button.addEventListener('click', () => {
            const dialogId = button.getAttribute('data-dialog-id');
            const dialog = dialogId ? document.getElementById(dialogId) : null;
            if (!dialog) {
                return;
            }

            if (typeof dialog.close === 'function') {
                dialog.close();
            } else {
                dialog.removeAttribute('open');
            }
        });
    });

    document.querySelectorAll('.round-delete-dialog').forEach((dialog) => {
        dialog.addEventListener('click', (event) => {
            const rect = dialog.getBoundingClientRect();
            const inside = rect.top <= event.clientY
                && event.clientY <= rect.top + rect.height
                && rect.left <= event.clientX
                && event.clientX <= rect.left + rect.width;

            if (!inside) {
                if (typeof dialog.close === 'function') {
                    dialog.close();
                } else {
                    dialog.removeAttribute('open');
                }
            }
        });
    });
})();
</script>
@endsection
