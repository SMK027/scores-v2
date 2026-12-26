@extends('layouts.main')

@section('content')
<div class="page-header">
    <h1>📬 Tickets de contact</h1>
    <a href="/admin" class="btn btn-outline">← Retour</a>
</div>

<div class="card mb-3">
    <div class="card-body">
        <form method="GET" action="/admin/contact" class="d-flex gap-1 flex-wrap align-center admin-filters">
            <select name="status" class="form-control" style="max-width:200px;">
                <option value="">Tous les statuts</option>
                @foreach ($statuses as $key => $label)
                    <option value="{{ $key }}" {!! $filterStatus === $key ? 'selected' : '' !!}>{{ $label }}</option>
                @endforeach
            </select>
            <select name="category" class="form-control" style="max-width:250px;">
                <option value="">Toutes les catégories</option>
                @foreach ($categories as $key => $label)
                    <option value="{{ $key }}" {!! $filterCategory === $key ? 'selected' : '' !!}>{{ $label }}</option>
                @endforeach
            </select>
            <button type="submit" class="btn btn-primary">Filtrer</button>
            @if ($filterStatus !== '' || $filterCategory !== '')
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
                            <th scope="col">Espace</th>
                            <th scope="col">Auteur</th>
                            <th scope="col">Catégorie</th>
                            <th scope="col">Sujet</th>
                            <th scope="col">Statut</th>
                            <th scope="col">Messages</th>
                            <th scope="col">Mis à jour</th>
                        </tr>
                    </thead>
                    <tbody>
                        @php
 foreach ($tickets as $t):
                            $statusBadge = match ($t['status']) {
                                'open'        => 'badge-success',
                                'in_progress' => 'badge-warning',
                                'closed'      => 'badge-secondary',
                                default       => '',
                            };
                        
@endphp
                        <tr>
                            <td data-label="#">{!! $t['id'] !!}</td>
                            <td data-label="Espace">{{ $t['space_name'] }}</td>
                            <td data-label="Auteur">{{ $t['author_username'] }}</td>
                            <td data-label="Catégorie">{{ \App\Models\ContactTicket::CATEGORIES[$t['category']] ?? $t['category'] }}</td>
                            <td data-label="Sujet">
                                <a href="/admin/contact/{!! $t['id'] !!}">{{ $t['subject'] }}</a>
                            </td>
                            <td data-label="Statut"><span class="badge {!! $statusBadge !!}">{{ \App\Models\ContactTicket::STATUSES[$t['status']] ?? $t['status'] }}</span></td>
                            <td data-label="Messages">{!! (int) $t['message_count'] !!}</td>
                            <td data-label="Mis à jour">{!! date('d/m/Y H:i', strtotime($t['updated_at'])) !!}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    @include('partials.pagination', ['pagination' => $pagination, 'path' => '/admin/contact', 'query' => ['status' => $filterStatus, 'category' => $filterCategory]])
@endif
@endsection
