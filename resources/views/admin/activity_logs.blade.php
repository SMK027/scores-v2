@extends('layouts.main')

@section('content')
@php
// ── Labels de scope ──
$scopeLabels = [
    'space'       => '🎮 Espace',
    'competition' => '⚽ Compétition',
    'admin'       => '🔧 Admin',
    'auth'        => '🔐 Auth',
];
$scopeBadges = [
    'space'       => 'badge-info',
    'competition' => 'badge-warning',
    'admin'       => 'badge-danger',
    'auth'        => 'badge-secondary',
];

// ── Labels d'action ──
$actionLabels = [
    // Auth
    'account.deletion.cancelled'     => 'Suppression de compte annulée',
    'account.deletion.finalized'     => 'Compte supprimé définitivement',
    'account.deletion.requested'     => 'Demande de suppression de compte',
    'email.verified'                 => 'Email vérifié',
    'login.remember'                 => 'Connexion par cookie',
    'login.success'                  => 'Connexion réussie',
    'login.success.api'              => 'Connexion API réussie',
    'logout'                         => 'Déconnexion',
    'password.change'                => 'Changement de mot de passe',
    'password.change.api'            => 'Changement de mot de passe (API)',
    'password.reset'                 => 'Réinitialisation de mot de passe',
    'register'                       => 'Inscription',
    'register.api'                   => 'Inscription (API)',
    // Admin
    'contact_ticket_reply'           => 'Réponse à un ticket',
    'contact_ticket_status'          => 'Changement de statut de ticket',
    'contact_ticket_triage'          => 'Tri d\'un ticket (catégorie, priorité, responsable, étiquettes)',
    'ticket_category.create'         => 'Création de catégorie de ticket',
    'ticket_category.update'         => 'Modification de catégorie de ticket',
    'ticket_category.delete'         => 'Suppression de catégorie de ticket',
    'ticket_tag.create'              => 'Création d\'étiquette de ticket',
    'ticket_tag.update'              => 'Modification d\'étiquette de ticket',
    'ticket_tag.delete'              => 'Suppression d\'étiquette de ticket',
    'fail2ban.update'                => 'Mise à jour Fail2Ban',
    'site.features_update'           => 'Fonctionnalités du site modifiées',
    'site.maintenance_on'            => 'Mode maintenance activé',
    'site.maintenance_off'           => 'Mode maintenance désactivé',
    'announcement.create'            => 'Création d\'annonce',
    'announcement.update'            => 'Modification d\'annonce',
    'announcement.enable'            => 'Annonce réactivée',
    'announcement.disable'           => 'Annonce désactivée',
    'announcement.delete'            => 'Suppression d\'annonce',
    'global_game_type.create'        => 'Création type de jeu global',
    'global_game_type.delete'        => 'Suppression type de jeu global',
    'global_game_type.update'        => 'Modification type de jeu global',
    'ip.ban'                         => 'Bannissement IP',
    'ip.unban'                       => 'Débannissement IP',
    'leaderboard_criteria.update'    => 'MAJ critères classement',
    'password_policy.update'         => 'MAJ politique mots de passe',
    'player.restore'                 => 'Restauration d\'un joueur',
    'space.auto_deleted'             => 'Espace supprimé (auto)',
    'space.deletion_cancelled'       => 'Suppression d\'espace annulée',
    'space.deletion_scheduled'       => 'Suppression d\'espace programmée',
    'space.restrictions_removed'     => 'Restrictions d\'espace retirées',
    'space.restrictions_updated'     => 'Restrictions d\'espace MAJ',
    'user.ban'                       => 'Bannissement utilisateur',
    'user.bypass_email_verification' => 'Bypass vérification email',
    'user.create'                    => 'Création de compte (admin)',
    'user.impersonate_start'         => 'Prise de contrôle de compte',
    'user.impersonate_stop'          => 'Fin de contrôle de compte',
    'user.password_reset_sent'       => 'Lien de réinit. envoyé',
    'user.restrictions_removed'      => 'Restrictions utilisateur retirées',
    'user.restrictions_updated'      => 'Restrictions utilisateur MAJ',
    'user.role_update'               => 'Modification de rôle',
    'user.unban'                     => 'Débannissement utilisateur',
    // Space
    'contact_ticket_create'          => 'Création de ticket',
    'game.comment_add'               => 'Ajout de commentaire',
    'game.comment_delete'            => 'Suppression de commentaire',
    'game.create'                    => 'Création de partie',
    'game.delete'                    => 'Suppression de partie',
    'game.status_change'             => 'Changement de statut de partie',
    'game.update'                    => 'Modification de partie',
    'game_type.create'               => 'Création de type de jeu',
    'game_type.delete'               => 'Suppression de type de jeu',
    'game_type.replace'              => 'Remplacement de type de jeu',
    'game_type.update'               => 'Modification de type de jeu',
    'invite.create'                  => 'Création d\'invitation',
    'invite.create_link'             => 'Création de lien d\'invitation',
    'invite.revoke'                  => 'Révocation d\'invitation',
    'member.accept_invite'           => 'Invitation acceptée',
    'member.cancel_invite'           => 'Invitation annulée',
    'member.decline_invite'          => 'Invitation déclinée',
    'member.invite'                  => 'Invitation d\'un membre',
    'member.join'                    => 'Arrivée d\'un membre',
    'member.leave'                   => 'Départ d\'un membre',
    'member.remove'                  => 'Retrait d\'un membre',
    'member.role_update'             => 'Modification de rôle membre',
    'member_card.activate'           => 'Activation carte membre',
    'member_card.deactivate'         => 'Désactivation carte membre',
    'member_card.delete'             => 'Suppression carte membre',
    'member_card.generate'           => 'Génération carte membre',
    'member_card.regenerate'         => 'Regénération carte membre',
    'player.create'                  => 'Création de joueur',
    'player.delete'                  => 'Suppression de joueur',
    'player.link_self'               => 'Association profil-joueur',
    'player.update'                  => 'Modification de joueur',
    'round.create'                   => 'Création de manche',
    'round.delete'                   => 'Suppression de manche',
    'round.scores_corrected'         => 'Correction de scores',
    'round.scores_saved'             => 'Enregistrement de scores',
    'round.status_change'            => 'Changement statut de manche',
    'space.create'                   => 'Création d\'espace',
    'space.delete'                   => 'Suppression d\'espace',
    'space.export'                   => 'Export d\'espace',
    'space.import'                   => 'Import d\'espace',
    'space.import.auto_restriction'  => 'Restriction auto après import',
    'space.update'                   => 'Modification d\'espace',
    // Compétition
    'competition.create'                  => 'Création de compétition',
    'competition.update'                  => 'Modification de compétition',
    'competition.activate'                => 'Activation de compétition',
    'competition.pause'                   => 'Mise en pause de compétition',
    'competition.resume'                  => 'Reprise de compétition',
    'competition.close'                   => 'Clôture de compétition',
    'competition.delete'                  => 'Suppression de compétition',
    'competition.member_card.verify'      => 'Vérification carte membre',
    'competition.player_register_self'    => 'Inscription joueur (auto)',
    'competition.player_register_staff'   => 'Inscription joueur (staff)',
    'competition.player_unregister'       => 'Désinscription joueur',
    'session.add'                         => 'Ajout de session',
    'session.login'                       => 'Connexion session',
    'session.logout'                      => 'Déconnexion session',
    'session.login.user'                  => 'Connexion utilisateur session',
    'session.login.user.api'              => 'Connexion utilisateur session (API)',
    'session.password_reset'              => 'Réinit. mot de passe session',
    'session.deactivate'                  => 'Désactivation session',
    'session.reactivate'                  => 'Réactivation session',
    'session.pause.self'                  => 'Pause session (auto)',
    'session.close.self'                  => 'Clôture session (auto)',
    'session.game_create'                 => 'Création partie (session)',
    'session.game_complete'               => 'Partie terminée (session)',
    'session.round_create'                => 'Création manche (session)',
    'session.round_status_change'         => 'Statut manche (session)',
    'session.round_delete'                => 'Suppression manche (session)',
    'session.scores_saved'                => 'Scores enregistrés (session)',
];

// ── Labels d'entité ──
$entityLabels = [
    'user'                 => 'Utilisateur',
    'space'                => 'Espace',
    'game'                 => 'Partie',
    'game_type'            => 'Type de jeu',
    'round'                => 'Manche',
    'player'               => 'Joueur',
    'competition'          => 'Compétition',
    'competition_session'  => 'Session',
    'space_invitation'     => 'Invitation',
    'space_member'         => 'Membre',
    'space_invite'         => 'Invitation',
    'user_ban'             => 'Bannissement',
    'ip_ban'               => 'Bannissement IP',
    'ip'                   => 'IP',
    'comment'              => 'Commentaire',
    'api'                  => 'API',
];

// ── Labels de clés de détail ──
$detailKeyLabels = [
    'username'                   => 'Utilisateur',
    'email'                      => 'Email',
    'role'                       => 'Rôle',
    'new_role'                   => 'Nouveau rôle',
    'old_role'                   => 'Ancien rôle',
    'reason'                     => 'Raison',
    'target_username'            => 'Cible',
    'target_id'                  => 'ID cible',
    'admin_username'             => 'Administrateur',
    'status'                     => 'Statut',
    'old_status'                 => 'Ancien statut',
    'new_status'                 => 'Nouveau statut',
    'name'                       => 'Nom',
    'space_name'                 => 'Espace',
    'player_name'                => 'Joueur',
    'game_type'                  => 'Type de jeu',
    'local_name'                 => 'Nom local',
    'global_name'                => 'Nom global',
    'category'                   => 'Catégorie',
    'subject'                    => 'Sujet',
    'ip'                         => 'IP',
    'duration'                   => 'Durée',
    'duration_minutes'           => 'Durée (min)',
    'expires_at'                 => 'Expire le',
    'banned_until'               => 'Banni jusqu\'à',
    'password_mode'              => 'Mode MDP',
    'permanent'                  => 'Permanent',
    'restrictions'               => 'Restrictions',
    'requested_by'               => 'Demandé par',
    'request_note'               => 'Note',
    'filename'                   => 'Fichier',
    'source_exported_at'         => 'Exporté le',
    'executed_at'                => 'Exécuté le',
    'effective_at'               => 'Effectif le',
    'reference'                  => 'Référence',
    'old_reference'              => 'Anc. référence',
    'new_reference'              => 'Nouv. référence',
    'referee'                    => 'Arbitre',
    'referee_name'               => 'Nom arbitre',
    'via'                        => 'Via',
    'signature_valid'            => 'Signature valide',
    'players'                    => 'Joueurs',
    'sessions'                   => 'Sessions',
    'games_moved'                => 'Parties déplacées',
    'round_number'               => 'Manche n°',
    'session_number'             => 'Session n°',
    'game_id'                    => 'Partie',
    'space_id'                   => 'Espace',
    'recent_checksum_failures'   => 'Échecs checksum',
    'threshold'                  => 'Seuil',
    'window_minutes'             => 'Fenêtre (min)',
    'by'                         => 'Par',
];
@endphp

<div class="page-header">
    <h1>📋 Journal d'activité</h1>
    <a href="/admin" class="btn btn-outline">← Retour</a>
</div>

<!-- Filtres -->
<form method="GET" action="/admin/logs" class="card mb-3">
    <div class="card-body">
        <div class="d-flex gap-1 flex-wrap align-items-end admin-filters">
            <div>
                <label for="f-scope" class="form-label">Portée</label>
                <select id="f-scope" name="scope" class="form-control" style="min-width:140px;">
                    <option value="">Tous</option>
                    <option value="space" {!! ($filters['scope'] ?? '') === 'space' ? 'selected' : '' !!}>🎮 Espace</option>
                    <option value="competition" {!! ($filters['scope'] ?? '') === 'competition' ? 'selected' : '' !!}>⚽ Compétition</option>
                    <option value="admin" {!! ($filters['scope'] ?? '') === 'admin' ? 'selected' : '' !!}>🔧 Administration</option>
                    <option value="auth" {!! ($filters['scope'] ?? '') === 'auth' ? 'selected' : '' !!}>🔐 Authentification</option>
                </select>
            </div>
            <div>
                <label for="f-action" class="form-label">Action</label>
                <input id="f-action" type="text" name="action" class="form-control" placeholder="ex: game.create" value="{{ $filters['action'] ?? '' }}" style="min-width:160px;">
            </div>
            <div>
                <label for="f-user" class="form-label">Utilisateur</label>
                <input id="f-user" type="text" name="user" class="form-control" data-suggest-url="/admin/users/search" placeholder="Nom d'utilisateur" value="{{ $filters['user'] ?? '' }}" style="min-width:160px;">
            </div>
            <div>
                <button type="submit" class="btn btn-primary">Filtrer</button>
                <a href="/admin/logs" class="btn btn-outline">Réinitialiser</a>
            </div>
        </div>
    </div>
</form>

<div class="card">
    <div class="card-body">
        @if (empty($logs))
            <div class="empty-state">
                <div class="empty-icon">📋</div>
                <p>Aucune entrée trouvée.</p>
            </div>
        @else
            <div class="table-responsive">
                <table class="table table-mobile-cards">
                    <thead>
                        <tr>
                            <th scope="col">Date</th>
                            <th scope="col">Portée</th>
                            <th scope="col">Action</th>
                            <th scope="col">Utilisateur</th>
                            <th scope="col">Entité</th>
                            <th scope="col">IP</th>
                            <th scope="col">Détails</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($logs as $log)
                            <tr>
                                <td data-label="Date" class="text-muted text-small" style="white-space:nowrap;">{!! date('d/m/Y H:i:s', strtotime($log['created_at'])) !!}</td>
                                <td data-label="Portée">
                                    @php $badgeClass = $scopeBadges[$log['scope']] ?? 'badge-secondary'; @endphp
                                    <span class="badge {!! $badgeClass !!} fs-xs">
                                        {!! $scopeLabels[$log['scope']] ?? e($log['scope']) !!}
                                        @if ($log['scope_id'])
                                            #{!! (int) $log['scope_id'] !!}
                                        @endif
                                    </span>
                                </td>
                                <td data-label="Action">
                                    @php $label = $actionLabels[$log['action']] ?? null; @endphp
                                    @if ($label)
                                        <span title="{{ $log['action'] }}">{!! $label !!}</span>
                                    @else
                                        <code style="font-size:0.85em;">{{ $log['action'] }}</code>
                                    @endif
                                </td>
                                <td data-label="Utilisateur">
                                    @if ($log['username'])
                                        <strong>{{ $log['username'] }}</strong>
                                    @elseif ($log['session_id'])
                                        <span class="text-muted">Session #{!! (int) $log['session_id'] !!}</span>
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                                <td data-label="Entité" class="text-small">
                                    @if ($log['entity_type'])
                                        {!! $entityLabels[$log['entity_type']] ?? e($log['entity_type']) !!}
                                        @if ($log['entity_id'])
                                            <span class="text-muted">#{!! (int) $log['entity_id'] !!}</span>
                                        @endif
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                                <td data-label="IP" class="text-muted text-small">{{ $log['ip_address'] ?? '—' }}</td>
                                <td data-label="Détails" class="text-small" style="max-width:300px;">
                                    @if ($log['details'])
                                        @php
                                            $details = json_decode($log['details'], true);
                                            if (is_array($details)):
                                        
@endphp
                                            <div style="display:flex;flex-wrap:wrap;gap:3px;" title="{{ $log['details'] }}">
                                                @foreach ($details as $k => $v)
                                                    @php
                                                        if (is_bool($v)) {
                                                            $value = $v ? 'oui' : 'non';
                                                        } elseif (is_array($v)) {
                                                            $value = json_encode($v, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
                                                        } elseif ($v === null) {
                                                            $value = '—';
                                                        } else {
                                                            $value = (string) $v;
                                                        }
                                                        $keyLabel = $detailKeyLabels[$k] ?? $k;
                                                    
@endphp
                                                    <span class="badge badge-secondary" style="font-size:0.7em;font-weight:normal;white-space:nowrap;">
                                                        <strong>{{ $keyLabel }}</strong> {{ $value }}
                                                    </span>
                                                @endforeach
                                            </div>
                                        @else
                                            <span class="text-muted">{{ mb_substr($log['details'], 0, 80) }}</span>
                                        @endif
                                    @else
                                        <span class="text-muted">—</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>

@include('partials.pagination', ['pagination' => $pagination, 'path' => '/admin/logs', 'query' => $filters])
@endsection
