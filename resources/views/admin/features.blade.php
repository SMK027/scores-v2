@extends('layouts.main')

@section('content')
<div class="page-header">
    <h1>🎛️ Fonctionnalités du site</h1>
    <a href="/admin" class="btn btn-outline">← Retour</a>
</div>

<div class="card">
    <div class="card-body">
        <p class="text-muted mb-2">
            Une fonctionnalité désactivée est masquée et refusée sur le site comme dans l'application mobile.
            Le staff global (modérateurs, administrateurs) garde l'accès pour vérifier ou dépanner.
            Le motif facultatif est ajouté au message affiché aux utilisateurs.
        </p>

        <form method="POST" action="/admin/features">
            {!! csrf_field() !!}

            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col" style="width:7rem;">Active</th>
                            <th scope="col">Fonctionnalité</th>
                            <th scope="col">Motif affiché si désactivée</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($features as $key => $feature)
                        <tr>
                            <td>
                                <label style="display:flex;align-items:center;gap:.5rem;cursor:pointer;">
                                    <input type="checkbox" name="enabled[{{ $key }}]" value="1" {!! $feature['enabled'] ? 'checked' : '' !!}
                                           style="width:18px;height:18px;accent-color:var(--primary,#4361ee);"
                                           aria-label="Activer : {{ $feature['label'] }}">
                                    @if ($feature['enabled'])
                                        <span class="badge badge-success">Oui</span>
                                    @else
                                        <span class="badge badge-danger">Non</span>
                                    @endif
                                </label>
                            </td>
                            <td>
                                <strong>{{ $feature['label'] }}</strong>
                                <div class="text-muted text-small">{{ $feature['description'] }}</div>
                            </td>
                            <td>
                                <input type="text" name="message[{{ $key }}]" class="form-control" maxlength="500"
                                       value="{{ $feature['message'] }}" placeholder="Ex. : retour prévu lundi."
                                       aria-label="Motif : {{ $feature['label'] }}">
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <button type="submit" class="btn btn-primary mt-1">Enregistrer</button>
        </form>
    </div>
</div>
@endsection
