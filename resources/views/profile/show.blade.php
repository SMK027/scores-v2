@extends('layouts.main')

@section('content')
<div class="page-header">
    <h1>Mon profil</h1>
    <div class="d-flex gap-1 flex-wrap">
        <a href="/profile/security" class="btn btn-outline"><i class="bi bi-shield-lock" aria-hidden="true"></i> Sécurité</a>
        <a href="/profile/notifications" class="btn btn-outline"><i class="bi bi-bell" aria-hidden="true"></i> Notifications</a>
        <a href="/profile/edit" class="btn btn-primary">Modifier</a>
    </div>
</div>

<div class="card">
    <div class="card-body">
        <div class="profile-header">
            @if (!empty($user['avatar']))
                <img src="{{ $user['avatar'] }}" alt="Avatar" class="profile-avatar">
            @else
                <div class="profile-avatar">👤</div>
            @endif
            <div class="profile-info">
                <h2>{{ $user['username'] }}</h2>
                <p class="profile-role">
                    <span class="badge badge-primary">{!! global_role_label($user['global_role']) !!}</span>
                </p>
                <p class="text-muted text-small">Membre depuis le {!! format_date($user['created_at'], 'd/m/Y') !!}</p>
            </div>
        </div>

        @if (!empty($user['bio']))
            <div class="mt-2">
                <h3>Biographie</h3>
                <p>{!! nl2br(e($user['bio'])) !!}</p>
            </div>
        @endif

        <div class="mt-2">
            <h3>Informations</h3>
            <table class="table">
                <tr>
                    <td class="font-bold">Email</td>
                    <td>
                        {{ $user['email'] }}
                        @if ($user['email_verified_at'])
                            <span class="badge badge-success" title="Vérifié le {!! format_date($user['email_verified_at']) !!}" style="margin-left:0.4rem;">✓ Vérifié</span>
                        @else
                            <span class="badge" style="background:#f59e0b;color:#fff;margin-left:0.4rem;">Non vérifié</span>
                            <a href="/account/verify-email" class="text-small" style="margin-left:0.4rem;">Vérifier</a>
                        @endif
                    </td>
                </tr>
                <tr>
                    <td class="font-bold">Nom d'utilisateur</td>
                    <td>{{ $user['username'] }}</td>
                </tr>
                <tr>
                    <td class="font-bold">Rôle</td>
                    <td>{!! global_role_label($user['global_role']) !!}</td>
                </tr>
                <tr>
                    <td class="font-bold">Inscrit le</td>
                    <td>{!! format_date($user['created_at']) !!}</td>
                </tr>
            </table>

        @if (!empty($winStats))
        <div class="card mt-3">
            <div class="card-header"><h3>🏆 Taux de victoire global</h3></div>
            <div class="card-body">
                <div class="stats-grid mb-2" style="grid-template-columns:repeat(3,1fr);">
                    <div class="stat-card">
                        <div class="stat-value">{!! $winStats['win_rate'] !!}%</div>
                        <div class="stat-label">Taux global</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-value">{!! $winStats['rounds_won'] !!}</div>
                        <div class="stat-label">Manches gagnées</div>
                    </div>
                    <div class="stat-card">
                        <div class="stat-value">{!! $winStats['rounds_played'] !!}</div>
                        <div class="stat-label">Manches jouées</div>
                    </div>
                </div>

                <h4 class="mt-2">Détail par espace</h4>
                <div class="table-responsive">
                    <table class="table table-sm">
                        <thead>
                            <tr>
                                <th scope="col">Espace</th>
                                <th scope="col" class="text-right">Manches jouées</th>
                                <th scope="col" class="text-right">Manches gagnées</th>
                                <th scope="col" class="text-right">Taux</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($winStats['breakdown'] as $row)
                            <tr>
                                <td>{{ $row['space_name'] }}</td>
                                <td class="text-right">{!! $row['played'] !!}</td>
                                <td class="text-right">{!! $row['won'] !!}</td>
                                <td class="text-right">
                                    @if ($row['rate'] !== null)
                                        {!! $row['rate'] !!}%
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="text-muted text-small mt-1">* Seules les manches terminées (<code>completed</code>) sont comptabilisées. En cas d'égalité au score, chaque joueur à égalité est compté comme gagnant.</p>
            </div>
        </div>
        @endif

        @include('partials.badges', ['badges' => $badges])
        </div>
    </div>
</div>
@endsection
