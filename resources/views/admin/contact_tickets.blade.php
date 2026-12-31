@extends('layouts.main')

@section('content')
@php
    $__hasFilter = count(array_filter($filters, fn ($v) => $v !== '')) > 0;
    $__byPriority = $summary['by_priority'];
@endphp
<div class="page-header">
    <h1>📬 Tickets de contact</h1>
    <div class="d-flex gap-1">
        <a href="/admin" class="btn btn-outline">← Retour</a>
        @if ($canConfigure)
            <a href="/admin/ticket-settings" class="btn btn-outline">🏷️ Catégories et étiquettes</a>
        @endif
    </div>
</div>

<div class="d-flex gap-1 flex-wrap mb-2" aria-label="Tickets non fermés">
    <a href="/admin/contact?priority=urgent" class="badge badge-danger">Urgents : {{ $__byPriority['urgent'] ?? 0 }}</a>
    <a href="/admin/contact?priority=high" class="badge badge-warning">Haute priorité : {{ $__byPriority['high'] ?? 0 }}</a>
    <a href="/admin/contact?assignee=none&amp;status=open" class="badge badge-secondary">Sans responsable : {{ $summary['unassigned'] }}</a>
    <a href="/admin/contact?assignee=me" class="badge badge-info">Mes tickets</a>
</div>

<div class="card mb-3">
    <div class="card-body">
        <form method="GET" action="/admin/contact" class="d-flex gap-1 flex-wrap align-center admin-filters">
            <select name="status" class="form-control" style="max-width:170px;" aria-label="Statut">
                <option value="">Tous les statuts</option>
                @foreach ($statuses as $key => $label)
                    <option value="{{ $key }}" @selected($filters['status'] === $key)>{{ $label }}</option>
                @endforeach
            </select>
            <select name="category" class="form-control" style="max-width:230px;" aria-label="Catégorie">
                <option value="">Toutes les catégories</option>
                @foreach ($categories as $key => $label)
                    <option value="{{ $key }}" @selected($filters['category'] === $key)>{{ $label }}</option>
                @endforeach
            </select>
            <select name="priority" class="form-control" style="max-width:170px;" aria-label="Priorité">
                <option value="">Toutes priorités</option>
                @foreach ($priorities as $key => $label)
                    <option value="{{ $key }}" @selected($filters['priority'] === $key)>{{ $label }}</option>
                @endforeach
            </select>
            <select name="assignee" class="form-control" style="max-width:200px;" aria-label="Responsable">
                <option value="">Tous les responsables</option>
                <option value="me" @selected($filters['assignee'] === 'me')>Moi</option>
                <option value="none" @selected($filters['assignee'] === 'none')>Sans responsable</option>
                @foreach ($staff as $id => $name)
                    <option value="{{ $id }}" @selected($filters['assignee'] === (string) $id)>{{ $name }}</option>
                @endforeach
            </select>
            @if ($tags)
            <select name="tag" class="form-control" style="max-width:180px;" aria-label="Étiquette">
                <option value="">Toutes étiquettes</option>
                @foreach ($tags as $tag)
                    <option value="{{ $tag['id'] }}" @selected($filters['tag'] === (string) $tag['id'])>{{ $tag['name'] }}</option>
                @endforeach
            </select>
            @endif
            <button type="submit" class="btn btn-primary">Filtrer</button>
            @if ($__hasFilter)
                <a href="/admin/contact" class="btn btn-outline">Réinitialiser</a>
            @endif
        </form>
    </div>
</div>

@if (empty($tickets))
    <div class="empty-state">
        <div class="empty-icon">📬</div>
        <p>Aucun ticket trouvé.</p>
    </div>
@else
    <div class="card">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-mobile-cards">
                    <thead>
                        <tr>
                            <th scope="col">#</th>
                            <th scope="col">Priorité</th>
                            <th scope="col">Sujet</th>
                            <th scope="col">Catégorie</th>
                            <th scope="col">Espace</th>
                            <th scope="col">Statut</th>
                            <th scope="col">Responsable</th>
                            <th scope="col">Messages</th>
                            <th scope="col">Mis à jour</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($tickets as $t)
                        @php
                            $statusBadge = match ($t['status']) {
                                'open'        => 'badge-success',
                                'in_progress' => 'badge-warning',
                                'closed'      => 'badge-secondary',
                                default       => '',
                            };
                        @endphp
                        <tr>
                            <td data-label="#">{{ $t['id'] }}</td>
                            <td data-label="Priorité">
                                <span class="badge {{ \App\Models\ContactTicket::PRIORITY_BADGES[$t['priority']] ?? '' }}">{{ \App\Models\ContactTicket::priorityLabel($t['priority']) }}</span>
                            </td>
                            <td data-label="Sujet">
                                <a href="/admin/contact/{{ $t['id'] }}">{{ $t['subject'] }}</a>
                                <div class="text-muted text-small">par {{ $t['author_username'] }}</div>
                                @if ($t['tags'])
                                    <div class="ticket-tags">
                                        @foreach ($t['tags'] as $tag)
                                            <span class="ticket-tag" style="--tag-color: {{ $tag['color'] }};">{{ $tag['name'] }}</span>
                                        @endforeach
                                    </div>
                                @endif
                            </td>
                            <td data-label="Catégorie">
                                <span class="ticket-category" style="--tag-color: {{ \App\Models\TicketCategory::color($t['category']) }};">{{ \App\Models\TicketCategory::label($t['category']) }}</span>
                            </td>
                            <td data-label="Espace">{{ $t['space_name'] }}</td>
                            <td data-label="Statut"><span class="badge {{ $statusBadge }}">{{ \App\Models\ContactTicket::statusLabel($t['status']) }}</span></td>
                            <td data-label="Responsable">{{ $t['assignee_username'] ?? '—' }}</td>
                            <td data-label="Messages">{{ (int) $t['message_count'] }}</td>
                            <td data-label="Mis à jour">{{ date('d/m/Y H:i', strtotime($t['updated_at'])) }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @include('partials.pagination', ['pagination' => $pagination, 'path' => '/admin/contact', 'query' => $filters])
@endif
@endsection
