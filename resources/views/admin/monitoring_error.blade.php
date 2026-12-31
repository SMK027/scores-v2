@extends('layouts.main')

@section('content')
<div class="page-header">
    <h1>{{ class_basename($error['exception_class']) }}</h1>
    <a href="/admin/monitoring" class="btn btn-outline">← Supervision</a>
</div>

<div class="card mb-3">
    <div class="card-body">
        <p class="monitoring-message">{{ $error['message'] }}</p>
        <dl class="monitoring-meta">
            <dt>Classe</dt><dd><code>{{ $error['exception_class'] }}</code></dd>
            <dt>Emplacement</dt><dd><code>{{ $error['file'] }}:{{ (int) $error['line'] }}</code></dd>
            <dt>Occurrences</dt><dd>{{ (int) $error['occurrences'] }}</dd>
            <dt>Première</dt><dd>{{ format_date($error['first_seen_at'], 'd/m/Y H:i:s') }}</dd>
            <dt>Dernière</dt><dd>{{ format_date($error['last_seen_at'], 'd/m/Y H:i:s') }}</dd>
            <dt>Dernière requête</dt><dd>{{ $error['last_method'] }} {{ $error['last_url'] }}</dd>
            @if ($error['last_user_id'])
                <dt>Compte</dt><dd>#{{ (int) $error['last_user_id'] }}</dd>
            @endif
            <dt>Statut</dt><dd>{{ $error['resolved_at'] ? 'Résolue le ' . format_date($error['resolved_at'], 'd/m/Y H:i') : 'Ouverte' }}</dd>
        </dl>
        @if ($error['resolved_at'] === null)
            <form method="POST" action="/admin/monitoring/errors/{{ (int) $error['id'] }}/resolve">
                {!! csrf_field() !!}
                <button type="submit" class="btn btn-primary">Marquer comme résolue</button>
            </form>
        @endif
    </div>
</div>

<div class="card">
    <div class="card-body">
        <h2 class="monitoring-title mb-2">Pile d'appels (première occurrence)</h2>
        <pre class="monitoring-trace">{{ $error['trace'] }}</pre>
    </div>
</div>
@endsection
