@extends('layouts.main')

@section('content')
<div class="page-header">
    <h1>🌐 Bannissements IP</h1>
    <a href="/admin/bans/ips/create" class="btn btn-danger">+ Bannir une IP</a>
</div>

<div class="d-flex gap-1 flex-wrap mb-2">
    <a href="/admin/bans/ips" class="btn {!! empty($filter) || $filter === 'all' ? 'btn-primary' : 'btn-outline' !!} btn-sm">Tous</a>
    <a href="/admin/bans/ips?filter=active" class="btn {!! $filter === 'active' ? 'btn-primary' : 'btn-outline' !!} btn-sm">Actifs</a>
    <a href="/admin/bans/ips?filter=expired" class="btn {!! $filter === 'expired' ? 'btn-primary' : 'btn-outline' !!} btn-sm">Expirés</a>
    <a href="/admin/bans/ips?filter=revoked" class="btn {!! $filter === 'revoked' ? 'btn-primary' : 'btn-outline' !!} btn-sm">Annulés</a>
</div>

@if (empty($bans))
    <div class="alert alert-info">Aucun bannissement IP trouvé.</div>
@else
    <div class="table-responsive">
        <table class="table table-mobile-cards">
            <thead>
                <tr>
                    <th scope="col">Adresse IP</th>
                    <th scope="col">Raison</th>
                    <th scope="col">Banni par</th>
                    <th scope="col">Date</th>
                    <th scope="col">Expiration</th>
                    <th scope="col">Statut</th>
                    <th scope="col"></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($bans as $ban)
                    @php
                        $isExpired = $ban['expires_at'] && strtotime($ban['expires_at']) < time();
                        $isRevoked = !$ban['is_active'] && $ban['revoked_by'];
                        $isActive  = $ban['is_active'] && !$isExpired;
                    
@endphp
                    <tr style="{!! ($isRevoked || $isExpired) ? 'opacity:0.6;' : '' !!}">
                        <td data-label="IP"><strong>{{ $ban['ip_address'] }}</strong></td>
                        <td data-label="Raison">{{ mb_strimwidth($ban['reason'], 0, 60, '…') }}</td>
                        <td data-label="Banni par">{!! $ban['banned_by_username'] ? e($ban['banned_by_username']) : '<em>Automatique</em>' !!}</td>
                        <td data-label="Date">{!! date('d/m/Y H:i', strtotime($ban['created_at'])) !!}</td>
                        <td data-label="Expiration">
                            @if ($ban['expires_at'] === null)
                                <span class="badge badge-danger">Permanent</span>
                            @else
                                {!! date('d/m/Y H:i', strtotime($ban['expires_at'])) !!}
                            @endif
                        </td>
                        <td data-label="Statut">
                            @if ($isRevoked)
                                <span class="badge badge-secondary">Annulé</span>
                            @elseif ($isExpired)
                                <span class="badge badge-warning">Expiré</span>
                            @else
                                <span class="badge badge-danger">Actif</span>
                            @endif
                        </td>
                        <td class="td-actions">
                            @if ($isActive && in_array(current_global_role(), ['admin', 'superadmin']))
                                <form class="d-inline" method="POST" action="/admin/bans/ips/{!! $ban['id'] !!}/revoke">
                                    {!! csrf_field() !!}
                                    <button class="btn btn-sm btn-outline" data-confirm="Annuler ce bannissement IP ?">Révoquer</button>
                                </form>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>

    @if ($pagination['lastPage'] > 1)
        <div class="pagination">
            @for ($p = 1; $p <= $pagination['lastPage']; $p++)
                <a href="/admin/bans/ips?page={!! $p !!}&filter={{ $filter }}"
                   class="btn btn-sm {!! $p == $pagination['page'] ? 'btn-primary' : 'btn-outline' !!}">
                    {!! $p !!}
                </a>
            @endfor
        </div>
    @endif
@endif
@endsection
