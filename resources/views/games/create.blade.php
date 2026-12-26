@extends('layouts.main')

@section('content')
<div class="page-header">
    <h1>Nouvelle partie</h1>
    <a href="/spaces/{!! $currentSpace['id'] !!}/games" class="btn btn-outline">← Retour</a>
</div>

<div class="card" style="max-width:700px;">
    <div class="card-body">
        <form method="POST" action="/spaces/{!! $currentSpace['id'] !!}/games/create">
            {!! csrf_field() !!}

            @php
                $oldPlayerIds = array_map('intval', (array) old('player_ids', []));
                $restrictedIds = array_map('intval', $restrictedGamePlayerIds ?? []);
            @endphp
            <div class="form-group">
                <label class="form-label" for="game_type_id">Type de jeu *</label>
                <select id="game_type_id" name="game_type_id" class="form-control" required data-combobox>
                    <option value="">Rechercher un type de jeu…</option>
                    @foreach ($gameTypes as $gt)
                        <option value="{{ $gt['id'] }}"
                                data-hint="{{ win_condition_label($gt['win_condition']) }}"
                                data-min="{{ (int) ($gt['min_players'] ?? 2) }}"
                                data-max="{{ $gt['max_players'] ?? '' }}"
                                @selected((int) old('game_type_id', 0) === (int) $gt['id'])>{{ $gt['name'] }}</option>
                    @endforeach
                </select>
            </div>

            <div class="form-group">
                <label class="form-label" for="player_ids">Joueurs *</label>
                <p id="player-count-info" class="form-hint mt-0 mb-half">Sélectionnez au moins 2 joueurs.</p>
                @if (!empty($restrictedIds))
                    <p class="text-warning text-small mb-half">
                        Les joueurs marqués "Banni des parties" restent visibles pour identification mais ne peuvent pas être sélectionnés.
                    </p>
                @endif
                <select id="player_ids" name="player_ids[]" class="form-control" multiple data-combobox
                        data-placeholder="Rechercher un joueur…" aria-describedby="player-count-info">
                    @foreach ($players as $p)
                        @php $restricted = in_array((int) $p['id'], $restrictedIds, true); @endphp
                        <option value="{{ $p['id'] }}"
                                @if ($restricted) disabled data-badge="Banni des parties" @endif
                                @selected(!$restricted && in_array((int) $p['id'], $oldPlayerIds, true))>{{ $p['name'] }}</option>
                    @endforeach
                </select>
                @if (empty($players))
                    <p class="text-muted">Aucun joueur disponible. <a href="/spaces/{!! $currentSpace['id'] !!}/players/create">Créer un joueur</a></p>
                @endif
            </div>

            <div class="form-group">
                <label class="form-label" for="notes">Notes (optionnel)</label>
                <textarea name="notes" id="notes" class="form-control" rows="3" placeholder="Notes sur la partie...">{{ old('notes') }}</textarea>
            </div>

            <div class="d-flex gap-1">
                <button type="submit" class="btn btn-primary">Créer la partie</button>
                <a href="/spaces/{!! $currentSpace['id'] !!}/games" class="btn btn-outline">Annuler</a>
            </div>
        </form>
    </div>
</div>

<script>
// Nombre de joueurs attendu selon le type de jeu choisi.
(() => {
    const select = document.getElementById('game_type_id');
    const info = document.getElementById('player-count-info');
    const update = () => {
        const opt = select.selectedOptions[0];
        if (!opt || !opt.value) { info.textContent = 'Sélectionnez au moins 2 joueurs.'; return; }
        const min = parseInt(opt.dataset.min, 10) || 2;
        const max = opt.dataset.max === '' ? null : parseInt(opt.dataset.max, 10);
        const s = (n) => n > 1 ? 's' : '';
        if (max !== null && min === max) info.textContent = 'Ce type de jeu nécessite exactement ' + min + ' joueur' + s(min) + '.';
        else if (max !== null) info.textContent = 'Sélectionnez entre ' + min + ' et ' + max + ' joueurs.';
        else info.textContent = 'Sélectionnez au minimum ' + min + ' joueur' + s(min) + '.';
    };
    select.addEventListener('change', update);
    update();
})();
</script>
@endsection
