{{-- Sélecteur de saison (GET ?season=). Paramètres : $seasons, $selectedSeason (ou null), $path. --}}
@if (!empty($seasons))
    <form method="GET" action="{{ $path }}" class="season-select">
        <label for="season-select" class="season-select-label">Période</label>
        <select id="season-select" name="season" class="form-control" onchange="this.form.submit()">
            <option value="">Tout l'historique</option>
            @foreach ($seasons as $s)
                <option value="{{ (int) $s['id'] }}" @selected($selectedSeason && (int) $selectedSeason['id'] === (int) $s['id'])>
                    {{ $s['name'] }}{{ $s['state'] === 'current' ? ' (en cours)' : '' }}
                </option>
            @endforeach
        </select>
        <noscript><button type="submit" class="btn btn-sm btn-outline">Afficher</button></noscript>
    </form>
@endif
