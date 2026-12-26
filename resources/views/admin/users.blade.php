@extends('layouts.main')

@section('content')
<div class="page-header">
    <h1>👥 Gestion des utilisateurs</h1>
    <div class="d-flex gap-1">
        @if (in_array(current_global_role(), ['admin', 'superadmin'], true))
            <a href="/admin/users/create" class="btn btn-primary">+ Créer un compte</a>
        @endif
        <a href="/admin" class="btn btn-outline">← Retour</a>
    </div>
</div>

<div class="card mb-3">
    <div class="card-body">
        <form method="GET" action="/admin/users" class="d-flex gap-1 flex-wrap align-center admin-filters">
            <input type="text" name="username" class="form-control" placeholder="Filtrer par pseudo" aria-label="Filtrer par pseudo" data-suggest-url="/admin/users/search"
                   value="{{ $filters['username'] ?? '' }}" style="max-width:220px;">

            <input type="text" name="email" class="form-control" placeholder="Filtrer par email"
                   value="{{ $filters['email'] ?? '' }}" style="max-width:240px;">

            <input type="date" name="created_date" class="form-control"
                   value="{{ $filters['created_date'] ?? '' }}" style="max-width:190px;">

            <select name="global_role" class="form-control" style="max-width:180px;">
                <option value="">Tous les rôles</option>
                <option value="user" {!! ($filters['global_role'] ?? '') === 'user' ? 'selected' : '' !!}>Utilisateur</option>
                <option value="moderator" {!! ($filters['global_role'] ?? '') === 'moderator' ? 'selected' : '' !!}>Modérateur</option>
                <option value="admin" {!! ($filters['global_role'] ?? '') === 'admin' ? 'selected' : '' !!}>Admin</option>
                <option value="superadmin" {!! ($filters['global_role'] ?? '') === 'superadmin' ? 'selected' : '' !!}>Superadmin</option>
            </select>

            <button type="submit" class="btn btn-primary">Filtrer</button>

            @if (!empty($filters['username']) || !empty($filters['email']) || !empty($filters['created_date']) || !empty($filters['global_role']))
                <a href="/admin/users" class="btn btn-outline">Réinitialiser</a>
            @endif
        </form>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <div class="table-responsive">
            <table class="table table-mobile-cards">
                <thead>
                    <tr>
                        <th scope="col">ID</th>
                        <th scope="col">Utilisateur</th>
                        <th scope="col">Email</th>
                        <th scope="col">Rôle global</th>
                        <th scope="col">Inscrit le</th>
                        @if (in_array(current_global_role(), ['admin', 'superadmin'], true))
                            <th scope="col" class="text-right">Actions</th>
                        @endif
                    </tr>
                </thead>
                <tbody>
                    @foreach ($users as $user)
                        <tr>
                            <td data-label="ID" class="text-muted">{!! $user['id'] !!}</td>
                            <td data-label="Utilisateur">
                                <strong>{{ $user['username'] }}</strong>
                            </td>
                            <td data-label="Email" class="text-muted">{{ $user['email'] }}</td>
                            <td data-label="Rôle">
                                <span class="badge {!! $user['global_role'] === 'superadmin' ? 'badge-danger' : ($user['global_role'] === 'admin' ? 'badge-warning' : ($user['global_role'] === 'moderator' ? 'badge-info' : '')) !!}">
                                    {!! global_role_label($user['global_role']) !!}
                                </span>
                            </td>
                            <td data-label="Inscrit le" class="text-muted text-small">{!! format_date($user['created_at']) !!}</td>
                            @if (in_array(current_global_role(), ['admin', 'superadmin'], true))
                                <td class="text-right td-actions">
                                    <div class="d-flex gap-1 justify-end admin-actions" style="display:inline-flex;flex-wrap:wrap;">
                                        @if (in_array($user['global_role'], ['admin', 'superadmin'], true))
                                            <span class="text-muted text-small">Compte protégé</span>
                                        @else
                                            <a href="/admin/users/{!! $user['id'] !!}/restrictions" class="btn btn-sm btn-outline{!! !empty($user['restrictions']) ? '-danger' : '' !!}">
                                                {!! !empty($user['restrictions']) ? '🔒 Restreint' : '🔒 Restrictions' !!}
                                            </a>
                                        @endif

                                        @if ($user['id'] != current_user_id() && empty($user['is_anonymized']))
                                            <a href="/admin/users/{!! $user['id'] !!}/reset-password" class="btn btn-sm btn-outline-warning">🔑 Reset MDP</a>
                                        @endif

                                        @if (!empty($user['email_verification_required']) && empty($user['email_verified_at']))
                                            <form class="d-inline" method="POST" action="/admin/users/{!! $user['id'] !!}/bypass-email">
                                                {!! csrf_field() !!}
                                                <button type="submit" class="btn btn-sm btn-outline" data-confirm="Bypass la vérification email pour {{ $user['username'] }} ?">📧 Bypass email</button>
                                            </form>
                                        @endif

                                        @if (current_global_role() === 'superadmin' && $user['id'] != current_user_id())
                                            <button type="button" class="btn btn-sm btn-outline" data-user-id="{!! (int) $user['id'] !!}" data-username="{{ $user['username'] }}" data-role="{{ $user['global_role'] }}" onclick="openRoleModal(+this.dataset.userId, this.dataset.username, this.dataset.role)">👑 Rôle</button>
                                            @if ($user['global_role'] !== 'superadmin')
                                            <form class="d-inline" method="POST" action="/admin/users/{!! $user['id'] !!}/impersonate">
                                                {!! csrf_field() !!}
                                                <button type="submit" class="btn btn-sm btn-outline-warning" data-confirm="Prendre le contrôle du compte de {{ $user['username'] }} ?">🎭 Contrôler</button>
                                            </form>
                                            @endif
                                        @elseif ($user['id'] == current_user_id())
                                            <span class="text-muted text-small">Vous</span>
                                        @endif
                                    </div>
                                </td>
                            @endif
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Pagination -->
@if ($pagination['lastPage'] > 1)
    @php
        $__paginationQuery = [
            'username' => $filters['username'] ?? '',
            'email' => $filters['email'] ?? '',
            'created_date' => $filters['created_date'] ?? '',
            'global_role' => $filters['global_role'] ?? '',
        ];
        $__paginationQuery = array_filter($__paginationQuery, static fn($v): bool => $v !== null && $v !== '');
    
@endphp
    <div class="pagination">
        @for ($i = 1; $i <= $pagination['lastPage']; $i++)
            @if ($i === $pagination['page'])
                <span class="active">{!! $i !!}</span>
            @else
                <a href="/admin/users?{{ http_build_query(array_merge($__paginationQuery, ['page' => $i])) }}">{!! $i !!}</a>
            @endif
        @endfor
    </div>
@endif

@if (current_global_role() === 'superadmin')
<!-- Modale de modification de rôle -->
<div class="modal-overlay" id="roleModal">
    <div class="modal modal-md">
        <h3>👑 Modifier le rôle</h3>
        <p>Modifier le rôle global de <strong id="roleModalUsername"></strong> :</p>
        <form method="POST" id="roleModalForm">
            {!! csrf_field() !!}
            <div class="form-group">
                <select name="global_role" id="roleModalSelect" class="form-control">
                    <option value="user">Utilisateur</option>
                    <option value="moderator">Modérateur</option>
                    <option value="admin">Admin</option>
                    <option value="superadmin">Superadmin</option>
                </select>
            </div>
            <div class="btn-group">
                <button type="button" class="btn btn-outline" onclick="closeRoleModal()">Annuler</button>
                <button type="submit" class="btn btn-primary">Enregistrer</button>
            </div>
        </form>
    </div>
</div>

<script>
function openRoleModal(userId, username, currentRole) {
    document.getElementById('roleModalUsername').textContent = username;
    document.getElementById('roleModalForm').action = '/admin/users/' + userId + '/role';
    document.getElementById('roleModalSelect').value = currentRole;
    document.getElementById('roleModal').classList.add('active');
}
function closeRoleModal() {
    document.getElementById('roleModal').classList.remove('active');
}
document.getElementById('roleModal').addEventListener('click', function (e) {
    if (e.target === this) closeRoleModal();
});
</script>
@endif
@endsection
