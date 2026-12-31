@extends('layouts.main')

@section('content')
@php
    $statusBadge = ['ok' => 'badge-success', 'warn' => 'badge-warning', 'fail' => 'badge-danger', 'off' => 'badge-secondary'];
    $statusLabel = ['ok' => 'OK', 'warn' => 'Dégradé', 'fail' => 'En panne', 'off' => 'Désactivé'];
    $checkLabel = ['database' => 'Base de données', 'realtime' => 'Temps réel (Reverb)', 'scheduler' => 'Planificateur', 'disk' => 'Disque'];
    $tabs = ['errors' => 'Erreurs ouvertes', 'resolved' => 'Résolues', 'slow' => 'Requêtes lentes'];
@endphp
<div class="page-header">
    <h1>Supervision</h1>
    <a href="/admin" class="btn btn-outline">← Retour</a>
</div>

<section class="card mb-3" aria-labelledby="health-title">
    <div class="card-body">
        <div class="d-flex align-center gap-1 flex-wrap mb-2">
            <h2 id="health-title" class="monitoring-title">Santé des services</h2>
            <span class="badge {{ $statusBadge[$health['status']] }}">{{ $statusLabel[$health['status']] }}</span>
            <a href="/api/health" class="text-small ml-auto">JSON (/api/health)</a>
        </div>
        <div class="monitoring-health">
            @foreach ($health['checks'] as $key => $check)
                <div class="monitoring-check">
                    <span class="monitoring-check-name">{{ $checkLabel[$key] ?? $key }}</span>
                    <span class="badge {{ $statusBadge[$check['status']] ?? 'badge-secondary' }}">{{ $statusLabel[$check['status']] ?? $check['status'] }}</span>
                    <span class="text-muted text-small">{{ $check['detail'] }}</span>
                </div>
            @endforeach
        </div>
    </div>
</section>

<nav class="d-flex gap-1 flex-wrap mb-3" aria-label="Sections de la supervision">
    @foreach ($tabs as $key => $label)
        <a href="/admin/monitoring?tab={{ $key }}" class="btn {{ $tab === $key ? 'btn-primary' : 'btn-outline' }}" @if ($tab === $key) aria-current="page" @endif>
            {{ $label }} <span class="badge badge-secondary">{{ $counts[$key] }}</span>
        </a>
    @endforeach
</nav>

<div class="card">
    <div class="card-body">
        @if ($tab === 'slow')
            <div class="d-flex align-center gap-1 flex-wrap mb-2">
                <p class="text-muted m-0">Requêtes SQL de plus de {{ $slowThreshold }} ms (réglage <code>SLOW_QUERY_MS</code>), regroupées par forme.</p>
                @if ($counts['slow'] > 0)
                    <form method="POST" action="/admin/monitoring/slow-queries/clear" class="ml-auto">
                        {!! csrf_field() !!}
                        <button type="submit" class="btn btn-sm btn-outline-danger" data-confirm="Vider la liste des requêtes lentes ?">Vider</button>
                    </form>
                @endif
            </div>
            <div class="table-responsive">
                <table class="table table-mobile-cards">
                    <thead>
                        <tr>
                            <th scope="col">Requête</th>
                            <th scope="col" class="text-right">Fois</th>
                            <th scope="col" class="text-right">Max</th>
                            <th scope="col" class="text-right">Moyenne</th>
                            <th scope="col">Dernière</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $row)
                            <tr>
                                <td data-label="Requête"><code class="monitoring-sql">{{ \Illuminate\Support\Str::limit($row['sql_pattern'], 400) }}</code>
                                    <div class="text-muted text-small">{{ \Illuminate\Support\Str::limit((string) $row['last_url'], 120) }}</div></td>
                                <td data-label="Fois" class="text-right">{{ (int) $row['occurrences'] }}</td>
                                <td data-label="Max" class="text-right">{{ number_format((int) $row['max_ms'], 0, ',', ' ') }} ms</td>
                                <td data-label="Moyenne" class="text-right">{{ number_format((int) $row['total_ms'] / max(1, (int) $row['occurrences']), 0, ',', ' ') }} ms</td>
                                <td data-label="Dernière">{{ format_date($row['last_seen_at'], 'd/m/Y H:i') }}</td>
                            </tr>
                        @empty
                            <tr><td colspan="5" class="text-muted">Aucune requête lente enregistrée.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @else
            @if ($tab === 'errors' && $counts['errors'] > 0)
                <form method="POST" action="/admin/monitoring/errors/resolve-all" class="mb-2">
                    {!! csrf_field() !!}
                    <button type="submit" class="btn btn-sm btn-outline" data-confirm="Marquer toutes les erreurs ouvertes comme résolues ?">Tout marquer comme résolu</button>
                </form>
            @endif
            <div class="table-responsive">
                <table class="table table-mobile-cards">
                    <thead>
                        <tr>
                            <th scope="col">Erreur</th>
                            <th scope="col" class="text-right">Fois</th>
                            <th scope="col">Dernière</th>
                            <th scope="col" class="text-right">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($rows as $row)
                            <tr>
                                <td data-label="Erreur">
                                    <a href="/admin/monitoring/errors/{{ (int) $row['id'] }}"><strong>{{ class_basename($row['exception_class']) }}</strong></a>
                                    <div>{{ \Illuminate\Support\Str::limit($row['message'], 180) }}</div>
                                    <div class="text-muted text-small">{{ $row['file'] }}:{{ (int) $row['line'] }}</div>
                                </td>
                                <td data-label="Fois" class="text-right">{{ (int) $row['occurrences'] }}</td>
                                <td data-label="Dernière">{{ format_date($row['last_seen_at'], 'd/m/Y H:i') }}</td>
                                <td data-label="Actions" class="text-right">
                                    @if ($row['resolved_at'] === null)
                                        <form method="POST" action="/admin/monitoring/errors/{{ (int) $row['id'] }}/resolve" class="d-inline">
                                            {!! csrf_field() !!}
                                            <button type="submit" class="btn btn-sm btn-outline">Résolue</button>
                                        </form>
                                    @else
                                        <span class="text-muted text-small">le {{ format_date($row['resolved_at'], 'd/m/Y') }}</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr><td colspan="4" class="text-muted">{{ $tab === 'errors' ? 'Aucune erreur ouverte.' : 'Aucune erreur résolue.' }}</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        @endif

        @include('partials.pagination', ['pagination' => $pagination, 'path' => '/admin/monitoring', 'query' => ['tab' => $tab]])
    </div>
</div>
@endsection
