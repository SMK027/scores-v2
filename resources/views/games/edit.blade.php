@extends('layouts.main')

@section('content')
<div class="page-header">
    <h1>Modifier la partie</h1>
    <a href="/spaces/{!! $currentSpace['id'] !!}/games/{!! $game['id'] !!}" class="btn btn-outline">← Retour</a>
</div>

<div class="card" style="max-width:700px;">
    <div class="card-body">
        <form method="POST" action="/spaces/{!! $currentSpace['id'] !!}/games/{!! $game['id'] !!}/edit">
            {!! csrf_field() !!}

            <div class="form-group">
                <label class="form-label" for="game_type_id">Type de jeu *</label>
                <select name="game_type_id" id="game_type_id" class="form-control" required>
                    <option value="">-- Choisir un type de jeu --</option>
                    @foreach ($gameTypes as $gt)
                        <option value="{!! $gt['id'] !!}" {!! $game['game_type_id'] == $gt['id'] ? 'selected' : '' !!}>
                            {{ $gt['name'] }} ({!! win_condition_label($gt['win_condition']) !!})
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="form-group">
                <label class="form-label">Joueurs *</label>
                <p class="text-muted text-small">Sélectionnez au moins 2 joueurs.</p>
                @php
                    $selectedPlayerIds = array_column($gamePlayers, 'player_id');
                
@endphp
                <div class="player-checkboxes" style="display:grid;grid-template-columns:repeat(auto-fill,minmax(200px,1fr));gap:0.5rem;">
                    @foreach ($players as $player)
                        <label class="checkbox-label" style="display:flex;align-items:center;gap:0.5rem;padding:0.5rem;border:1px solid var(--gray-light);border-radius:var(--radius);cursor:pointer;">
                            <input type="checkbox" name="player_ids[]" value="{!! $player['id'] !!}"
                                {!! in_array($player['id'], $selectedPlayerIds) ? 'checked' : '' !!}>
                            <span>{{ $player['name'] }}</span>
                        </label>
                    @endforeach
                </div>
            </div>

            <div class="form-group">
                <label class="form-label" for="notes">Notes (optionnel)</label>
                <textarea name="notes" id="notes" class="form-control" rows="3">{{ $game['notes'] ?? '' }}</textarea>
            </div>

            <div class="d-flex gap-1">
                <button type="submit" class="btn btn-primary">Enregistrer</button>
                <a href="/spaces/{!! $currentSpace['id'] !!}/games/{!! $game['id'] !!}" class="btn btn-outline">Annuler</a>
            </div>
        </form>
    </div>
</div>
@endsection
