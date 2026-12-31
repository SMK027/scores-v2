@extends('layouts.main')

@section('content')
<div class="page-header">
    <h1>📢 Annonces</h1>
    <div class="d-flex gap-1">
        <a href="/admin" class="btn btn-outline">← Retour</a>
        <a href="/admin/announcements/create" class="btn btn-primary">+ Nouvelle annonce</a>
    </div>
</div>

<p class="text-muted mb-2">
    Les annonces s'affichent en bandeau en haut du site et dans l'application mobile, pendant leur période de diffusion.
    Pour fermer le site, utilisez plutôt le <a href="/admin/maintenance">mode maintenance</a>.
</p>

@php
    $__statusLabels = [
        'active'    => ['En ligne', 'badge-success'],
        'scheduled' => ['Programmée', 'badge-info'],
        'expired'   => ['Terminée', 'badge-secondary'],
        'disabled'  => ['Désactivée', 'badge-secondary'],
    ];
@endphp

@if (empty($announcements))
    <div class="empty-state">
        <div class="empty-icon">📢</div>
        <p>Aucune annonce pour le moment.</p>
        <a href="/admin/announcements/create" class="btn btn-primary">Créer une annonce</a>
    </div>
@else
    @foreach ($announcements as $a)
        @php [$__label, $__class] = $__statusLabels[\App\Models\Announcement::status($a)]; @endphp
        <div class="card mb-2">
            <div class="card-body">
                <div class="d-flex align-center gap-1 flex-wrap mb-1">
                    <span class="badge {{ $__class }}">{{ $__label }}</span>
                    <span class="badge badge-secondary">{{ \App\Models\Announcement::TYPES[$a['type']] ?? $a['type'] }}</span>
                    <span class="text-muted text-small">
                        {{ \App\Models\Announcement::AUDIENCES[$a['audience']] ?? $a['audience'] }}
                        · {{ $a['starts_at'] ? 'du ' . format_date($a['starts_at']) : 'dès maintenant' }}
                        {{ $a['ends_at'] ? 'au ' . format_date($a['ends_at']) : '· sans fin' }}
                        @if (!empty($a['author_username'])) · par {{ $a['author_username'] }} @endif
                    </span>
                    <div class="d-flex gap-1" style="margin-left:auto;">
                        <a href="/admin/announcements/{{ $a['id'] }}/edit" class="btn btn-sm btn-outline">Modifier</a>
                        <form class="d-inline" method="POST" action="/admin/announcements/{{ $a['id'] }}/toggle">
                            {!! csrf_field() !!}
                            <button type="submit" class="btn btn-sm btn-outline">{{ $a['is_active'] ? 'Désactiver' : 'Réactiver' }}</button>
                        </form>
                        <form class="d-inline" method="POST" action="/admin/announcements/{{ $a['id'] }}/delete">
                            {!! csrf_field() !!}
                            <button type="submit" class="btn btn-sm btn-outline-danger" data-confirm="Supprimer définitivement cette annonce ?">Supprimer</button>
                        </form>
                    </div>
                </div>
                @include('partials.announcement_banner', ['a' => $a, 'preview' => true])
            </div>
        </div>
    @endforeach
@endif
@endsection
