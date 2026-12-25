@extends('layouts.main')

@section('content')
<div class="page-header">
    <h1>Modifier la compétition</h1>
    <a href="/spaces/{!! $currentSpace['id'] !!}/competitions/{!! $competition['id'] !!}" class="btn btn-outline btn-sm">← Retour</a>
</div>

<div class="card">
    <div class="card-body">
        <form method="POST" action="/spaces/{!! $currentSpace['id'] !!}/competitions/{!! $competition['id'] !!}/edit">
            {!! csrf_field() !!}

            <div class="form-group">
                <label for="name" class="form-label">Nom de la compétition *</label>
                <input type="text" id="name" name="name" @error('name') aria-invalid="true" @enderror class="form-control" required autofocus maxlength="200"
                       value="{{ old('name', $competition['name']) }}">
                @error('name')<div class="form-error" role="alert">{{ $message }}</div>@enderror
            </div>

            <div class="form-group">
                <label for="description" class="form-label">Description</label>
                <textarea id="description" name="description" @error('description') aria-invalid="true" @enderror class="form-control" rows="3" maxlength="1000">{{ old('description', $competition['description'] ?? '') }}</textarea>
                @error('description')<div class="form-error" role="alert">{{ $message }}</div>@enderror
            </div>

            <div class="d-flex gap-2">
                <div class="form-group" style="flex:1;">
                    <label for="starts_at" class="form-label">Date de début *</label>
                    <input type="datetime-local" id="starts_at" name="starts_at" @error('starts_at') aria-invalid="true" @enderror class="form-control" required
                           value="{{ old('starts_at', date('Y-m-d\TH:i', strtotime($competition['starts_at']))) }}">
                    @error('starts_at')<div class="form-error" role="alert">{{ $message }}</div>@enderror
                </div>
                <div class="form-group" style="flex:1;">
                    <label for="ends_at" class="form-label">Date de fin *</label>
                    <input type="datetime-local" id="ends_at" name="ends_at" @error('ends_at') aria-invalid="true" @enderror class="form-control" required
                           value="{{ old('ends_at', date('Y-m-d\TH:i', strtotime($competition['ends_at']))) }}">
                    @error('ends_at')<div class="form-error" role="alert">{{ $message }}</div>@enderror
                </div>
            </div>

            <div class="form-group">
                <label class="form-label">Types de jeu autorisés *</label>
                <div id="selected-game-types" class="d-flex gap-1 flex-wrap" style="margin-bottom:0.5rem;"></div>
                <div class="autocomplete-wrapper" style="position:relative;max-width:540px;">
                    <input type="text" id="game_type_search" class="form-control" placeholder="Rechercher un type de jeu..." autocomplete="off">
                    <div id="game_type_options" class="autocomplete-list" style="display:none;position:absolute;top:100%;left:0;right:0;max-height:240px;overflow-y:auto;background:#fff;border:1px solid var(--gray-light);border-radius:var(--radius);margin-top:0.25rem;z-index:1000;box-shadow:0 4px 6px rgba(0,0,0,0.1);"></div>
                </div>
            </div>

            <div class="form-group">
                <button type="submit" class="btn btn-primary">Enregistrer les modifications</button>
            </div>
        </form>
    </div>
</div>

<script>
(function() {
    const availableGameTypes = {!! json_encode(array_map(fn($gt) => [
        'id' => (int) $gt['id'],
        'name' => $gt['name'],
        'win_condition' => win_condition_label($gt['win_condition']),
    ], $gameTypes ?? []), JSON_UNESCAPED_UNICODE) !!};
    const preselectedIds = {!! json_encode(array_values(array_map('intval', $selectedGameTypeIds ?? []))) !!};

    const selectedContainer = document.getElementById('selected-game-types');
    const searchInput = document.getElementById('game_type_search');
    const optionsContainer = document.getElementById('game_type_options');
    const form = document.querySelector('form[action*="/competitions/"]');
    const selectedIds = new Set(preselectedIds);

    function hideOptions() {
        optionsContainer.style.display = 'none';
    }

    function renderSelected() {
        selectedContainer.innerHTML = '';

        selectedIds.forEach((id) => {
            const gt = availableGameTypes.find((item) => item.id === id);
            if (!gt) return;

            const tag = document.createElement('span');
            tag.style.cssText = 'display:inline-flex;align-items:center;gap:0.35rem;padding:0.3rem 0.55rem;border-radius:20px;background:var(--primary);color:#fff;font-size:0.85rem;';
            tag.innerHTML = '<span>' + gt.name + '</span>'
                + '<input type="hidden" name="allowed_game_type_ids[]" value="' + gt.id + '">'
                + '<button type="button" class="gt-remove" data-id="' + gt.id + '" style="background:none;border:none;color:#fff;cursor:pointer;font-size:1rem;line-height:1;">&times;</button>';
            selectedContainer.appendChild(tag);
        });
    }

    function renderOptions(items) {
        const filtered = items.filter((item) => !selectedIds.has(item.id));
        if (filtered.length === 0) {
            optionsContainer.innerHTML = '<div style="padding:0.65rem;color:var(--gray);">Aucun type disponible.</div>';
            optionsContainer.style.display = 'block';
            return;
        }

        optionsContainer.innerHTML = filtered.map((gt) => (
            '<div class="gt-option" data-id="' + gt.id + '" style="padding:0.65rem;border-bottom:1px solid var(--gray-light);cursor:pointer;">'
            + '<strong>' + gt.name + '</strong> <span class="text-muted text-small">(' + gt.win_condition + ')</span>'
            + '</div>'
        )).join('');

        optionsContainer.querySelectorAll('.gt-option').forEach((el) => {
            el.addEventListener('click', () => {
                selectedIds.add(parseInt(el.dataset.id, 10));
                renderSelected();
                searchInput.value = '';
                renderOptions(availableGameTypes);
                searchInput.focus();
            });
        });

        optionsContainer.style.display = 'block';
    }

    selectedContainer.addEventListener('click', (event) => {
        const btn = event.target.closest('.gt-remove');
        if (!btn) return;
        selectedIds.delete(parseInt(btn.dataset.id, 10));
        renderSelected();
        renderOptions(availableGameTypes);
    });

    searchInput.addEventListener('focus', () => renderOptions(availableGameTypes));
    searchInput.addEventListener('input', () => {
        const q = searchInput.value.trim().toLowerCase();
        const filtered = q === ''
            ? availableGameTypes
            : availableGameTypes.filter((gt) => gt.name.toLowerCase().includes(q));
        renderOptions(filtered);
    });

    document.addEventListener('click', (event) => {
        if (!event.target.closest('.autocomplete-wrapper')) {
            hideOptions();
        }
    });

    form.addEventListener('submit', (event) => {
        if (selectedIds.size === 0) {
            event.preventDefault();
            alert('Veuillez sélectionner au moins un type de jeu autorisé.');
        }
    });

    renderSelected();
})();
</script>
@endsection
