@extends('layouts.main')

@section('content')
<div class="page-header">
    <h1>📬 Contact modération</h1>
    @if (feature_enabled('contact'))
    <a href="/spaces/{!! $currentSpace['id'] !!}/contact/create" class="btn btn-primary">+ Nouveau ticket</a>
    @endif
</div>

@if (empty($tickets['data']))
    <div class="empty-state">
        <div class="empty-icon">📬</div>
        <p>Aucun ticket de contact.</p>
        @if (feature_enabled('contact'))
        <a href="/spaces/{!! $currentSpace['id'] !!}/contact/create" class="btn btn-primary">Contacter la modération</a>
        @endif
    </div>
@else
    <div class="card">
        <div class="card-body">
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col">#</th>
                            <th scope="col">Catégorie</th>
                            <th scope="col">Sujet</th>
                            <th scope="col">Statut</th>
                            <th scope="col">Messages</th>
                            <th scope="col">Date</th>
                        </tr>
                    </thead>
                    <tbody>
                        @php
 foreach ($tickets['data'] as $t):
                            $statusBadge = match ($t['status']) {
                                'open'        => 'badge-success',
                                'in_progress' => 'badge-warning',
                                'closed'      => 'badge-secondary',
                                default       => '',
                            };
                        
@endphp
                        <tr>
                            <td>{!! $t['id'] !!}</td>
                            <td>{{ \App\Models\ContactTicket::CATEGORIES[$t['category']] ?? $t['category'] }}</td>
                            <td>
                                <a href="/spaces/{!! $currentSpace['id'] !!}/contact/{!! $t['id'] !!}">
                                    {{ $t['subject'] }}
                                </a>
                            </td>
                            <td><span class="badge {!! $statusBadge !!}">{{ \App\Models\ContactTicket::STATUSES[$t['status']] ?? $t['status'] }}</span></td>
                            <td>{!! (int) $t['message_count'] !!}</td>
                            <td>{!! date('d/m/Y H:i', strtotime($t['created_at'])) !!}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@endif
@endsection
