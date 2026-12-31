@extends('layouts.main')

@section('content')
@php $spaceId = (int) $currentSpace['id']; @endphp
<div class="page-header">
    <h1>{{ $season ? 'Modifier la saison' : 'Nouvelle saison' }}</h1>
    <a href="/spaces/{!! $spaceId !!}/seasons" class="btn btn-outline">← Saisons</a>
</div>

<div class="card" style="max-width:560px">
    <div class="card-body">
        <form method="POST" action="/spaces/{!! $spaceId !!}/seasons{{ $season ? '/' . (int) $season['id'] . '/edit' : '/create' }}">
            {!! csrf_field() !!}
            <div class="form-group">
                <label for="name">Nom</label>
                <input type="text" id="name" name="name" class="form-control" required maxlength="100"
                       value="{{ old('name', $season['name'] ?? '') }}" placeholder="Saison 2027">
            </div>
            <div class="d-flex gap-1 flex-wrap">
                <div class="form-group">
                    <label for="starts_on">Début</label>
                    <input type="date" id="starts_on" name="starts_on" class="form-control" required value="{{ old('starts_on', $season['starts_on'] ?? '') }}">
                </div>
                <div class="form-group">
                    <label for="ends_on">Fin (incluse)</label>
                    <input type="date" id="ends_on" name="ends_on" class="form-control" required value="{{ old('ends_on', $season['ends_on'] ?? '') }}">
                </div>
            </div>
            <p class="text-muted text-small">Les saisons d'un espace ne peuvent pas se chevaucher. Une manche compte pour la saison où elle s'est terminée.</p>
            <button type="submit" class="btn btn-primary">{{ $season ? 'Enregistrer' : 'Créer la saison' }}</button>
        </form>
    </div>
</div>
@endsection
