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
                <select name="game_type_id" id="game_type_id" class="form-control" required data-combobox>
                    <option value="">-- Choisir un type de jeu --</option>
                    @foreach ($gameTypes as $gt)
                        <option value="{{ $gt['id'] }}" data-hint="{{ win_condition_label($gt['win_condition']) }}" @selected($game['game_type_id'] == $gt['id'])>{{ $gt['name'] }}</option>
                    @endforeach
                </select>
            </div>

            <div class="form-group">
                <label class="form-label" for="player_ids">Joueurs *</label>
                <p id="player-count-info" class="form-hint mt-0 mb-half">Sélectionnez au moins 2 joueurs.</p>
                @php
                    $selectedPlayerIds = array_map('intval', array_column($gamePlayers, 'player_id'));
                @endphp
                <select id="player_ids" name="player_ids[]" class="form-control" multiple data-combobox
                        data-placeholder="Rechercher un joueur…" aria-describedby="player-count-info">
                    @foreach ($players as $player)
                        <option value="{{ $player['id'] }}" @selected(in_array((int) $player['id'], $selectedPlayerIds, true))>{{ $player['name'] }}</option>
                    @endforeach
                </select>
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
