@extends('layouts.main')

@section('content')
<div class="page-header">
    <h1>🛠️ Mode maintenance</h1>
    <a href="/admin" class="btn btn-outline">← Retour</a>
</div>

@if ($active)
    <div class="alert alert-danger alert-persistent">
        <strong>Le site est actuellement fermé au public.</strong>
        Seuls les membres du staff global peuvent naviguer ; les visiteurs et l'application mobile reçoivent la page de maintenance.
    </div>
@elseif ($enabled && $startsAt)
    <div class="alert alert-warning alert-persistent">
        <strong>Maintenance programmée le {{ $startsAt->format('d/m/Y à H:i') }}.</strong>
        Un bandeau prévient les utilisateurs d'ici là.
    </div>
@else
    <div class="alert alert-success alert-persistent">Le site est ouvert.</div>
@endif

<div class="card mb-3">
    <div class="card-body">
        <form method="POST" action="/admin/maintenance">
            {!! csrf_field() !!}
            <input type="hidden" name="action" value="enable">

            <div class="form-group">
                <label for="message" class="form-label">Message affiché aux visiteurs</label>
                <textarea id="message" name="message" class="form-control" rows="3" maxlength="2000"
                          placeholder="{{ $defaultMessage }}">{{ $message }}</textarea>
                <span class="form-hint">Laissez vide pour utiliser le message par défaut.</span>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="starts_at" class="form-label">Début (facultatif)</label>
                    <input type="datetime-local" id="starts_at" name="starts_at" class="form-control"
                           value="{{ $startsAt?->format('Y-m-d\TH:i') }}">
                    <span class="form-hint">Vide : maintenance immédiate. Heure de Paris.</span>
                </div>
                <div class="form-group">
                    <label for="ends_at" class="form-label">Retour estimé (facultatif)</label>
                    <input type="datetime-local" id="ends_at" name="ends_at" class="form-control"
                           value="{{ $endsAt?->format('Y-m-d\TH:i') }}">
                    <span class="form-hint">Indicatif : affiché aux visiteurs, la maintenance reste active jusqu'à sa désactivation.</span>
                </div>
            </div>

            <button type="submit" class="btn btn-danger"
                    data-confirm="Fermer le site au public (ou programmer la fermeture) ?">
                {{ $enabled ? 'Mettre à jour la maintenance' : 'Activer la maintenance' }}
            </button>
        </form>

        @if ($enabled)
        <form method="POST" action="/admin/maintenance" class="mt-1">
            {!! csrf_field() !!}
            <input type="hidden" name="action" value="disable">
            <button type="submit" class="btn btn-success">Rouvrir le site</button>
        </form>
        @endif
    </div>
</div>

<p class="text-muted text-small">
    Pendant la maintenance, la connexion reste accessible pour que le staff puisse se connecter.
    En secours depuis le serveur : <code>php artisan scores:maintenance off</code>.
</p>
@endsection
