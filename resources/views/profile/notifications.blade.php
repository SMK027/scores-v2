@extends('layouts.main')

@section('content')
<div class="page-header">
    <div>
        <h1><i class="bi bi-bell" aria-hidden="true"></i> Notifications</h1>
        <p class="text-muted text-small">Choisissez, pour chaque type d'événement, où vous souhaitez être prévenu(e).</p>
    </div>
    <a href="/profile" class="btn btn-outline">← Mon profil</a>
</div>

@if ($deviceCount === 0)
    <div class="alert alert-info">Les notifications push arrivent sur l'application mobile Scores : connectez-vous-y et autorisez les notifications pour les recevoir.</div>
@endif
@if ($emailUnverified)
    <div class="alert alert-warning">Votre adresse email n'est pas vérifiée : aucun email de notification ne vous sera envoyé tant qu'elle ne l'est pas.</div>
@endif

<form method="POST" action="/profile/notifications" class="card">
    {!! csrf_field() !!}
    <div class="table-responsive">
        <table class="table notif-prefs">
            <caption class="sr-only">Canaux de notification par type d'événement</caption>
            <thead>
                <tr>
                    <th scope="col">Événement</th>
                    @foreach ($channels as $channel => $label)
                        <th scope="col" class="text-center">{{ $label }}</th>
                    @endforeach
                </tr>
            </thead>
            <tbody>
                @foreach ($categories as $key => $category)
                    <tr>
                        <th scope="row">
                            <span class="notif-prefs-label">{{ $category['label'] }}</span>
                            <span class="notif-prefs-help text-muted text-small">{{ $category['help'] }}</span>
                        </th>
                        @foreach ($channels as $channel => $label)
                            <td class="text-center">
                                <input type="checkbox" class="form-check-input" name="prefs[{{ $key }}][{{ $channel }}]" value="1"
                                       id="pref-{{ $key }}-{{ $channel }}" @checked($preferences[$key][$channel])
                                       aria-label="{{ $category['label'] }} : {{ $label }}">
                            </td>
                        @endforeach
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
    <div class="card-body d-flex justify-between align-center flex-wrap gap-1">
        <span class="text-muted text-small">Par défaut, tout arrive dans l'appli ; le push et l'email ne servent qu'aux invitations.</span>
        <button type="submit" class="btn btn-primary">Enregistrer</button>
    </div>
</form>
@endsection
