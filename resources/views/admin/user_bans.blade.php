@extends('layouts.main')

@section('content')
<div class="page-header">
    <h1>🚫 Bannissements de comptes</h1>
    <div class="d-flex gap-1">
        <a href="/admin" class="btn btn-outline">← Retour</a>
        <a href="/admin/bans/users/create" class="btn btn-primary">+ Bannir un compte</a>
    </div>
</div>

<!-- Filtres -->
<div class="d-flex gap-1 mb-3 flex-wrap">
    <a href="/admin/bans/users" class="btn btn-sm {!! $filter === 'all' ? 'btn-primary' : 'btn-outline' !!}">Tous</a>
    <a href="/admin/bans/users?filter=active" class="btn btn-sm {!! $filter === 'active' ? 'btn-primary' : 'btn-outline' !!}">Actifs</a>
    <a href="/admin/bans/users?filter=expired" class="btn btn-sm {!! $filter === 'expired' ? 'btn-primary' : 'btn-outline' !!}">Expirés</a>
    <a href="/admin/bans/users?filter=revoked" class="btn btn-sm {!! $filter === 'revoked' ? 'btn-primary' : 'btn-outline' !!}">Annulés</a>
</div>

<div class="card">
    <div class="card-body">
        @if (empty($bans))
            <div class="empty-state">
                <div class="empty-icon">🚫</div>
                <p>Aucun bannissement trouvé.</p>
            </div>
        @else
            <div class="table-responsive">
                <table class="table table-mobile-cards">
                    <thead>
                        <tr>
                            <th scope="col">Utilisateur</th>
                            <th scope="col">Raison</th>
                            <th scope="col">Banni par</th>
                            <th scope="col">Date</th>
                            <th scope="col">Expiration</th>
                            <th scope="col">Statut</th>
                            @if (in_array(current_global_role(), ['admin', 'superadmin']))
                                <th scope="col" class="text-right">Actions</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($bans as $ban)
                            @php
                                $isExpired = $ban['expires_at'] && strtotime($ban['expires_at']) <= time();
                                $isActive = $ban['is_active'] && !$isExpired;
                                $isRevoked = !$ban['is_active'];
                            
@endphp
                            <tr style="{!! $isRevoked ? 'opacity:0.5;' : ($isExpired ? 'opacity:0.7;' : '') !!}">
                                <td data-label="Utilisateur">
                                    <strong>{{ $ban['user_username'] }}</strong>
                                    <div class="text-muted text-small">{{ $ban['user_email'] }}</div>
                                </td>
                                <td data-label="Raison" style="max-width:250px;">
                                    <span title="{{ $ban['reason'] }}">{{ truncate($ban['reason'], 80) }}</span>
                                </td>
                                <td data-label="Banni par" class="text-muted">
                                    {!! $ban['banned_by_username'] ? e($ban['banned_by_username']) : '<em>Automatique</em>' !!}
                                </td>
                                <td data-label="Date" class="text-muted text-small">{!! format_date($ban['created_at']) !!}</td>
                                <td data-label="Expiration">
                                    @if ($ban['expires_at'])
                                        <span class="text-small">{!! format_date($ban['expires_at']) !!}</span>
                                    @else
                                        <span class="badge badge-danger fs-xs">Permanent</span>
                                    @endif
                                </td>
                                <td data-label="Statut">
                                    @if ($isRevoked)
                                        <span class="badge badge-secondary fs-xs">Annulé</span>
                                        @if ($ban['revoked_by_username'])
                                            <div class="text-muted text-small">par {{ $ban['revoked_by_username'] }}</div>
                                        @endif
                                    @elseif ($isExpired)
                                        <span class="badge badge-warning fs-xs">Expiré</span>
                                    @else
                                        <span class="badge badge-danger fs-xs">Actif</span>
                                    @endif
                                </td>
                                @if (in_array(current_global_role(), ['admin', 'superadmin']))
                                    <td class="text-right td-actions">
                                        @if ($isActive)
                                            <form class="d-inline" method="POST" action="/admin/bans/users/{!! $ban['id'] !!}/revoke">
                                                {!! csrf_field() !!}
                                                <button type="submit" class="btn btn-sm btn-outline-danger" data-confirm="Annuler ce bannissement ?">Annuler</button>
                                            </form>
                                        @else
                                            <span class="text-muted text-small">—</span>
                                        @endif
                                    </td>
                                @endif
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>

@if ($pagination['lastPage'] > 1)
    <div class="pagination">
        @for ($i = 1; $i <= $pagination['lastPage']; $i++)
            @if ($i === $pagination['page'])
                <span class="active">{!! $i !!}</span>
            @else
                <a href="/admin/bans/users?page={!! $i !!}&filter={{ $filter }}">{!! $i !!}</a>
            @endif
        @endfor
    </div>
@endif
@endsection
