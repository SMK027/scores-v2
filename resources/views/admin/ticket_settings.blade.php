@extends('layouts.main')

@section('content')
<div class="page-header">
    <h1>🏷️ Catégories et étiquettes des tickets</h1>
    <a href="/admin/contact" class="btn btn-outline">← Tickets</a>
</div>

<div class="card mb-3">
    <div class="card-header"><h3>Catégories</h3></div>
    <div class="card-body">
        <p class="text-muted mb-2">
            Choisies par les espaces à la création d'un ticket. La priorité par défaut est appliquée aux nouveaux tickets.
            Une catégorie utilisée ne peut pas être supprimée : désactivez-la pour ne plus la proposer.
        </p>

        @foreach ($categories as $c)
            @php $__used = $usage[$c['slug']] ?? 0; @endphp
            <form method="POST" action="/admin/ticket-settings/categories/{{ $c['id'] }}/edit" class="ticket-settings-row">
                {!! csrf_field() !!}
                <input type="color" name="color" value="{{ $c['color'] }}" aria-label="Couleur de {{ $c['label'] }}" class="ticket-color-input">
                <input type="text" name="label" value="{{ $c['label'] }}" maxlength="100" required class="form-control" aria-label="Libellé">
                <input type="text" name="description" value="{{ $c['description'] }}" maxlength="255" class="form-control" placeholder="Description (facultatif)" aria-label="Description">
                <select name="default_priority" class="form-control" aria-label="Priorité par défaut">
                    @foreach ($priorities as $key => $label)
                        <option value="{{ $key }}" @selected($c['default_priority'] === $key)>{{ $label }}</option>
                    @endforeach
                </select>
                <input type="number" name="position" value="{{ $c['position'] }}" min="0" max="999" class="form-control ticket-position-input" aria-label="Ordre">
                <label class="d-flex align-center gap-1" style="white-space:nowrap;">
                    <input type="checkbox" name="is_active" value="1" @checked($c['is_active'])> Active
                </label>
                <span class="text-muted text-small" style="white-space:nowrap;">{{ $__used }} ticket(s)</span>
                <button type="submit" class="btn btn-sm btn-outline">Enregistrer</button>
                @if ($__used === 0)
                    <button type="submit" class="btn btn-sm btn-outline-danger" formaction="/admin/ticket-settings/categories/{{ $c['id'] }}/delete"
                            data-confirm="Supprimer la catégorie « {{ $c['label'] }} » ?">Supprimer</button>
                @endif
            </form>
        @endforeach

        <h4 class="mt-2">Nouvelle catégorie</h4>
        <form method="POST" action="/admin/ticket-settings/categories/create" class="ticket-settings-row">
            {!! csrf_field() !!}
            <input type="color" name="color" value="#6b7280" aria-label="Couleur" class="ticket-color-input">
            <input type="text" name="label" maxlength="100" required class="form-control" placeholder="Libellé" aria-label="Libellé">
            <input type="text" name="description" maxlength="255" class="form-control" placeholder="Description (facultatif)" aria-label="Description">
            <select name="default_priority" class="form-control" aria-label="Priorité par défaut">
                @foreach ($priorities as $key => $label)
                    <option value="{{ $key }}" @selected($key === 'normal')>{{ $label }}</option>
                @endforeach
            </select>
            <button type="submit" class="btn btn-sm btn-primary">Ajouter</button>
        </form>
    </div>
</div>

<div class="card mb-3">
    <div class="card-header"><h3>Étiquettes</h3></div>
    <div class="card-body">
        <p class="text-muted mb-2">
            Posées par la modération pour regrouper les tickets (plusieurs par ticket). Elles ne sont jamais montrées aux espaces.
        </p>

        @forelse ($tags as $tag)
            <form method="POST" action="/admin/ticket-settings/tags/{{ $tag['id'] }}/edit" class="ticket-settings-row">
                {!! csrf_field() !!}
                <input type="color" name="color" value="{{ $tag['color'] }}" aria-label="Couleur de {{ $tag['name'] }}" class="ticket-color-input">
                <input type="text" name="name" value="{{ $tag['name'] }}" maxlength="50" required class="form-control" aria-label="Nom">
                <a href="/admin/contact?tag={{ $tag['id'] }}" class="text-small" style="white-space:nowrap;">{{ (int) $tag['usage_count'] }} ticket(s)</a>
                <button type="submit" class="btn btn-sm btn-outline">Enregistrer</button>
                <button type="submit" class="btn btn-sm btn-outline-danger" formaction="/admin/ticket-settings/tags/{{ $tag['id'] }}/delete"
                        data-confirm="Supprimer l'étiquette « {{ $tag['name'] }} » ? Elle sera retirée des tickets.">Supprimer</button>
            </form>
        @empty
            <p class="text-muted">Aucune étiquette pour le moment.</p>
        @endforelse

        <h4 class="mt-2">Nouvelle étiquette</h4>
        <form method="POST" action="/admin/ticket-settings/tags/create" class="ticket-settings-row">
            {!! csrf_field() !!}
            <input type="color" name="color" value="#6b7280" aria-label="Couleur" class="ticket-color-input">
            <input type="text" name="name" maxlength="50" required class="form-control" placeholder="Ex. : doublon, en attente du joueur" aria-label="Nom">
            <button type="submit" class="btn btn-sm btn-primary">Ajouter</button>
        </form>
    </div>
</div>
@endsection
