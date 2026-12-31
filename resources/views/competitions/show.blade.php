@extends('layouts.main')

@section('content')
<div class="page-header">
    <div>
        <h1>
            🏆 {{ $competition['name'] }}
            @php
            $statusBadge = match ($competition['status']) {
                'planned' => 'badge-warning',
                'active'  => 'badge-success',
                'paused'  => 'badge-info',
                'closed'  => 'badge-secondary',
                default   => '',
            };
            $statusLabel = match ($competition['status']) {
                'planned' => 'Planifiée',
                'active'  => 'Active',
                'paused'  => 'En pause',
                'closed'  => 'Clôturée',
                default   => $competition['status'],
            };
            
@endphp
            <span class="badge {!! $statusBadge !!}" style="font-size:0.5em;vertical-align:middle;">{!! $statusLabel !!}</span>
        </h1>
        <p class="text-muted text-small">
            Du {!! date('d/m/Y H:i', strtotime($competition['starts_at'])) !!}
            au {!! date('d/m/Y H:i', strtotime($competition['ends_at'])) !!}
            — Créée par {{ $competition['creator_name'] ?? 'Inconnu' }}
        </p>
        @if ($competition['description'])
            <p>{!! nl2br(e($competition['description'])) !!}</p>
        @endif
    </div>
    <div class="d-flex gap-1 flex-wrap">
        <a href="/spaces/{!! $currentSpace['id'] !!}/competitions" class="btn btn-outline btn-sm">← Retour</a>
        <a href="/spaces/{!! (int) $currentSpace['id'] !!}/competitions/{!! (int) $competition['id'] !!}/bracket" class="btn btn-outline btn-sm"><i class="bi bi-diagram-3" aria-hidden="true"></i> Tableau</a>
        <a href="/spaces/{!! (int) $currentSpace['id'] !!}/competitions/{!! (int) $competition['id'] !!}/calendar.ics" class="btn btn-outline btn-sm" download title="Ajouter à mon agenda"><i class="bi bi-calendar-plus" aria-hidden="true"></i> Agenda</a>
        @if (!empty($assignedArbitrationSession))
            <form class="d-inline" method="POST" action="/competition/sessions/{!! (int) $assignedArbitrationSession['id'] !!}/open">
                {!! csrf_field() !!}
                <button class="btn btn-sm btn-primary">Ouvrir la session d'arbitrage</button>
            </form>
        @endif
        @if ($isStaff)
            @if ($competition['status'] !== 'closed')
                <a href="/spaces/{!! $currentSpace['id'] !!}/competitions/{!! $competition['id'] !!}/edit" class="btn btn-sm btn-outline" title="Modifier">
                    <i class="bi bi-pencil"></i> Modifier
                </a>
            @endif
            @if ($competition['status'] === 'planned')
                <form class="d-inline" method="POST" action="/spaces/{!! $currentSpace['id'] !!}/competitions/{!! $competition['id'] !!}/activate">
                    {!! csrf_field() !!}
                    <button class="btn btn-sm btn-success" data-confirm="Activer la compétition ?">▶ Activer</button>
                </form>
            @endif
            @if ($competition['status'] === 'active')
                <form class="d-inline" method="POST" action="/spaces/{!! $currentSpace['id'] !!}/competitions/{!! $competition['id'] !!}/pause">
                    {!! csrf_field() !!}
                    <button class="btn btn-sm btn-info" data-confirm="Mettre en pause ? Les arbitres ne pourront plus saisir.">⏸ Pause</button>
                </form>
                <form class="d-inline" method="POST" action="/spaces/{!! $currentSpace['id'] !!}/competitions/{!! $competition['id'] !!}/close">
                    {!! csrf_field() !!}
                    <button class="btn btn-sm btn-warning" data-confirm="Clôturer ? Toutes les sessions seront désactivées.">⏹ Clôturer</button>
                </form>
            @endif
            @if ($competition['status'] === 'paused')
                <form class="d-inline" method="POST" action="/spaces/{!! $currentSpace['id'] !!}/competitions/{!! $competition['id'] !!}/resume">
                    {!! csrf_field() !!}
                    <button class="btn btn-sm btn-success" data-confirm="Reprendre la compétition ?">▶ Reprendre</button>
                </form>
                <form class="d-inline" method="POST" action="/spaces/{!! $currentSpace['id'] !!}/competitions/{!! $competition['id'] !!}/close">
                    {!! csrf_field() !!}
                    <button class="btn btn-sm btn-warning" data-confirm="Clôturer ? Toutes les sessions seront désactivées.">⏹ Clôturer</button>
                </form>
            @endif
            <form class="d-inline" method="POST" action="/spaces/{!! $currentSpace['id'] !!}/competitions/{!! $competition['id'] !!}/delete">
                {!! csrf_field() !!}
                <button class="btn btn-sm btn-danger" data-confirm="Supprimer cette compétition ?"><i class="bi bi-trash"></i></button>
            </form>
        @endif
    </div>
</div>

<div class="card mb-3">
    <div class="card-header">
        <h3>Types de jeu autorisés ({!! count($allowedGameTypes ?? []) !!})</h3>
    </div>
    <div class="card-body">
        @if (empty($allowedGameTypes))
            <p class="text-muted">Aucun type de jeu autorisé.</p>
        @else
            <div class="d-flex gap-1 flex-wrap">
                @foreach ($allowedGameTypes as $gt)
                    <span class="badge badge-primary">{{ $gt['name'] }}</span>
                @endforeach
            </div>
        @endif
    </div>
</div>

<div class="card mb-3">
    <div class="card-header d-flex justify-between align-center">
        <h3>Compétiteurs inscrits ({!! count($registeredPlayers ?? []) !!})</h3>
        @if (!empty($canSelfRegister) && !$isSelfRegistered && $competition['status'] !== 'closed')
            <form class="d-inline" method="POST" action="/spaces/{!! $currentSpace['id'] !!}/competitions/{!! $competition['id'] !!}/register">
                {!! csrf_field() !!}
                <button class="btn btn-sm btn-success" data-confirm="Confirmer votre inscription à cette compétition ?">Je m'inscris</button>
            </form>
        @elseif (!empty($isSelfRegistered))
            <span class="badge badge-success">Vous êtes inscrit</span>
        @endif
    </div>
    <div class="card-body">
        @if ($isStaff && $competition['status'] !== 'closed')
            <form method="POST" action="/spaces/{!! $currentSpace['id'] !!}/competitions/{!! $competition['id'] !!}/participants/add" class="mb-2" id="participant-add-form">
                {!! csrf_field() !!}
                <div class="d-flex gap-1 flex-wrap align-center" style="max-width:640px;">
                    <div class="autocomplete-wrapper" style="position:relative;flex:1;min-width:280px;">
                        <input type="text" id="participant_search" class="form-control form-control-sm" placeholder="Rechercher un membre/joueur de l'espace..." autocomplete="off">
                        <input type="hidden" name="player_id" id="participant_player_id" required>
                        <div id="participant_options" class="autocomplete-list" style="display:none;position:absolute;top:100%;left:0;right:0;max-height:260px;overflow-y:auto;background:var(--surface);border:1px solid var(--gray-light);border-radius:var(--radius);margin-top:0.25rem;z-index:1000;box-shadow:0 4px 6px rgba(0,0,0,0.1);"></div>
                    </div>
                    <button class="btn btn-sm btn-outline">+ Inscrire</button>
                </div>
            </form>
            <p class="text-muted text-small">Un joueur sans compte lié doit être inscrit ici par un membre de l'équipe.</p>
        @endif

        @if (empty($registeredPlayers))
            <p class="text-muted">Aucun compétiteur inscrit pour le moment.</p>
        @else
            <div class="table-responsive">
                <table class="table table-sm">
                    <thead>
                        <tr>
                            <th scope="col">Joueur</th>
                            <th scope="col">Compte lié</th>
                            <th scope="col">Inscription</th>
                            @if ($isStaff)<th scope="col"></th>@endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($registeredPlayers as $rp)
                            <tr>
                                <td><strong>{{ $rp['name'] }}</strong></td>
                                <td>
                                    @if (!empty($rp['linked_username']))
                                        <span class="badge badge-info">{{ $rp['linked_username'] }}</span>
                                    @else
                                        <span class="text-muted">Aucun</span>
                                    @endif
                                </td>
                                <td class="text-muted text-small">{!! !empty($rp['registered_at']) ? date('d/m/Y H:i', strtotime($rp['registered_at'])) : '—' !!}</td>
                                @if ($isStaff)
                                    <td>
                                        <form class="d-inline" method="POST" action="/spaces/{!! $currentSpace['id'] !!}/competitions/{!! $competition['id'] !!}/participants/{!! (int) $rp['id'] !!}/remove">
                                            {!! csrf_field() !!}
                                            <button class="btn btn-sm btn-outline" data-confirm="Désinscrire ce joueur de la compétition ?">Retirer</button>
                                        </form>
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

<script>
(function() {
    const participantInput = document.getElementById('participant_search');
    const participantHidden = document.getElementById('participant_player_id');
    const participantOptions = document.getElementById('participant_options');
    const participantForm = document.getElementById('participant-add-form');

    if (!participantInput || !participantHidden || !participantOptions || !participantForm) {
        return;
    }

    const players = {!! json_encode(array_map(fn($p) => [
        'id' => (int) $p['id'],
        'name' => $p['name'],
        'linked_username' => $p['linked_username'] ?? null,
    ], $allSpacePlayers ?? []), JSON_UNESCAPED_UNICODE) !!};

    function hideOptions() {
        participantOptions.style.display = 'none';
    }

    function renderOptions(items) {
        if (items.length === 0) {
            participantOptions.innerHTML = '<div class="cell-muted">Aucun membre correspondant.</div>';
            participantOptions.style.display = 'block';
            return;
        }

        participantOptions.innerHTML = items.map((p) => (
            '<div class="participant-option" data-id="' + p.id + '" data-name="' + p.name.replace(/"/g, '&quot;') + '" style="padding:0.65rem;border-bottom:1px solid var(--gray-light);cursor:pointer;display:flex;justify-content:space-between;gap:0.5rem;">'
            + '<span>' + p.name + '</span>'
            + (p.linked_username ? '<span class="text-muted text-small">compte: ' + p.linked_username + '</span>' : '<span class="text-muted text-small">sans compte</span>')
            + '</div>'
        )).join('');

        participantOptions.querySelectorAll('.participant-option').forEach((el) => {
            el.addEventListener('click', () => {
                participantHidden.value = el.dataset.id;
                participantInput.value = el.dataset.name;
                hideOptions();
            });
        });

        participantOptions.style.display = 'block';
    }

    participantInput.addEventListener('focus', () => {
        renderOptions(players);
    });

    participantInput.addEventListener('input', () => {
        const query = participantInput.value.trim().toLowerCase();
        participantHidden.value = '';
        const filtered = query === ''
            ? players
            : players.filter((p) =>
                p.name.toLowerCase().includes(query)
                || (p.linked_username && p.linked_username.toLowerCase().includes(query))
            );
        renderOptions(filtered);
    });

    participantForm.addEventListener('submit', (event) => {
        if (!participantHidden.value) {
            event.preventDefault();
            ScoresDialog.alert('Veuillez sélectionner un compétiteur via l\'auto-complétion.');
        }
    });

    document.addEventListener('click', (event) => {
        if (!event.target.closest('.autocomplete-wrapper')) {
            hideOptions();
        }
    });
})();
</script>

<!-- Écran géant -->
@if ($isStaff)
<div class="card mb-3" id="ecran-geant">
    <div class="card-header"><h3>📺 Écran géant</h3></div>
    <div class="card-body">
        <p class="text-muted">Page en lecture seule pour un projecteur ou une télévision : classement, parties en cours et derniers résultats, mis à jour en direct. Elle s'ouvre sans compte : ne partagez le lien qu'avec l'équipe qui l'affiche.</p>
        @if (!empty($competition['screen_token']))
            @php $screenUrl = rtrim((string) config('app.url'), '/') . '/screen/' . $competition['screen_token']; @endphp
            <div class="d-flex gap-1 flex-wrap align-center mb-2">
                <input type="text" class="form-control" readonly value="{{ $screenUrl }}" aria-label="Lien de l'écran géant" style="max-width:520px" onclick="this.select()">
                <a href="/screen/{{ $competition['screen_token'] }}" target="_blank" rel="noopener" class="btn btn-primary btn-sm">Ouvrir</a>
            </div>
            <div class="d-flex gap-1 flex-wrap">
                <form method="POST" action="/spaces/{!! (int) $currentSpace['id'] !!}/competitions/{!! (int) $competition['id'] !!}/screen" class="d-inline">
                    {!! csrf_field() !!}
                    <button type="submit" class="btn btn-sm btn-outline" data-confirm="Créer un nouveau lien ? L'ancien cessera de fonctionner.">Nouveau lien</button>
                </form>
                <form method="POST" action="/spaces/{!! (int) $currentSpace['id'] !!}/competitions/{!! (int) $competition['id'] !!}/screen/revoke" class="d-inline">
                    {!! csrf_field() !!}
                    <button type="submit" class="btn btn-sm btn-outline-danger" data-confirm="Désactiver l'écran géant ? Le lien cessera de fonctionner.">Désactiver</button>
                </form>
            </div>
        @else
            <form method="POST" action="/spaces/{!! (int) $currentSpace['id'] !!}/competitions/{!! (int) $competition['id'] !!}/screen">
                {!! csrf_field() !!}
                <button type="submit" class="btn btn-primary btn-sm">Créer le lien</button>
            </form>
        @endif
    </div>
</div>
@endif

<!-- Sessions -->
<div class="card mb-3">
    <div class="card-header d-flex justify-between align-center">
        <h3>Sessions ({!! count($sessions) !!})</h3>
        @if ($isStaff && $competition['status'] !== 'closed')
            <form method="POST" action="/spaces/{!! $currentSpace['id'] !!}/competitions/{!! $competition['id'] !!}/sessions/add" class="d-flex gap-1">
                {!! csrf_field() !!}
                <div class="autocomplete-wrapper" style="position:relative;width:250px;">
                    <input
                        type="text"
                        class="form-control form-control-sm"
                        id="show_referee_member_search"
                        placeholder="Membre de l'espace (optionnel)"
                        autocomplete="off"
                    >
                    <input type="hidden" name="referee_user_id" id="show_referee_member_id">
                    <div
                        id="show_referee_member_options"
                        class="autocomplete-list"
                        style="display:none;position:absolute;top:100%;left:0;right:0;max-height:220px;overflow-y:auto;background:var(--surface);border:1px solid var(--gray-light);border-radius:var(--radius);margin-top:0.25rem;z-index:1000;box-shadow:0 4px 6px rgba(0,0,0,0.1);"
                    ></div>
                </div>
                <input type="text" name="referee_name" class="form-control form-control-sm" placeholder="Nom de l'arbitre" style="width:150px;">
                <div style="width:200px;">
                    <input type="email" name="referee_email" id="show_referee_email" class="form-control form-control-sm" placeholder="Email (optionnel)">
                    <div id="show_referee_email_warning" class="text-danger text-small" style="display:none;margin-top:0.25rem;"></div>
                </div>
                <button class="btn btn-sm btn-primary">+ Session</button>
            </form>
        @endif
    </div>
    <div class="card-body">
        @if ($isStaff && session()->has('referee_passwords'))
            <div class="alert alert-warning" role="status">
                <strong>Mots de passe générés — notez-les maintenant, ils ne seront plus affichés :</strong>
                <ul style="margin:0.5rem 0 0;">
                    @foreach (session('referee_passwords') as $generated)
                        <li>Session <strong>#{!! (int) $generated['session_number'] !!}</strong> ({{ $generated['referee_name'] }}) : <code>{{ $generated['password'] }}</code></li>
                    @endforeach
                </ul>
            </div>
        @endif
        @if (empty($sessions))
            <p class="text-muted text-center">Aucune session.</p>
        @else
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col">#</th>
                            <th scope="col">Arbitre</th>
                            <th scope="col">Parties</th>
                            <th scope="col">Statut</th>
                            @if ($isStaff)
                                <th scope="col">Actions</th>
                            @endif
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($sessions as $s)
                        <tr>
                            <td><strong>{!! (int) $s['session_number'] !!}</strong></td>
                            <td>
                                {{ $s['referee_name'] }}
                                @if (!empty($s['referee_user_username']))
                                    <span class="badge badge-info" style="margin-left:0.35rem;">compte lié: {{ $s['referee_user_username'] }}</span>
                                @endif
                                @if (!empty($s['referee_email']))
                                    <span class="text-muted text-small">({{ $s['referee_email'] }})</span>
                                @endif
                            </td>
                            <td>{!! (int) $s['game_count'] !!}</td>
                            <td>
                                @if ($s['is_locked'])
                                    <span class="badge badge-danger">🔒 Verrouillée</span>
                                @elseif ($s['is_active'])
                                    <span class="badge badge-success">Active</span>
                                @else
                                    <span class="badge badge-secondary">Inactive</span>
                                @endif
                            </td>
                            @if ($isStaff)
                                <td class="d-flex gap-1 flex-wrap">
                                    <form class="d-inline" method="POST" action="/spaces/{!! $currentSpace['id'] !!}/competitions/{!! $competition['id'] !!}/sessions/{!! $s['id'] !!}/reset-password">
                                        {!! csrf_field() !!}
                                        <button type="submit" class="btn btn-sm btn-outline" data-confirm="Réinitialiser le mot de passe de cette session ?" title="Réinitialiser MDP" aria-label="Réinitialiser MDP">🔑</button>
                                    </form>
                                    @if ($s['is_active'])
                                        <form class="d-inline" method="POST" action="/spaces/{!! $currentSpace['id'] !!}/competitions/{!! $competition['id'] !!}/sessions/{!! $s['id'] !!}/deactivate">
                                            {!! csrf_field() !!}
                                            <button type="submit" class="btn btn-sm btn-warning" data-confirm="Interrompre cette session ? L'arbitre sera déconnecté." title="Interrompre" aria-label="Interrompre">⏹</button>
                                        </form>
                                    @else
                                        <form class="d-inline" method="POST" action="/spaces/{!! $currentSpace['id'] !!}/competitions/{!! $competition['id'] !!}/sessions/{!! $s['id'] !!}/reactivate">
                                            {!! csrf_field() !!}
                                            <button type="submit" class="btn btn-sm btn-success" data-confirm="Réactiver cette session ?" title="Réactiver" aria-label="Réactiver">▶</button>
                                        </form>
                                    @endif
                                </td>
                            @endif
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if ($isStaff)
                <div class="card mt-2" style="background:var(--bg-secondary); border:1px dashed var(--border-color);">
                    <div class="card-body text-small">
                        <strong>Connexion des arbitres :</strong>
                        Competition ID <code>{!! (int) $competition['id'] !!}</code>, URL <code>/competition/login</code>.
                        <p class="text-muted mt-1 mb-0">
                            Les mots de passe ne sont affichés qu'à leur création et envoyés par email aux arbitres.
                            En cas d'oubli, utilisez 🔑 pour en générer un nouveau.
                        </p>
                    </div>
                </div>
            @endif
        @endif
    </div>
</div>

<script>
(function() {
    const memberSearch = document.getElementById('show_referee_member_search');
    const memberHidden = document.getElementById('show_referee_member_id');
    const memberOptions = document.getElementById('show_referee_member_options');
    const emailInput = document.getElementById('show_referee_email');
    const emailWarning = document.getElementById('show_referee_email_warning');

    if (!memberSearch || !memberHidden || !memberOptions) {
        return;
    }

    const members = {!! json_encode(array_map(fn($m) => [
        'id' => (int) $m['id'],
        'username' => $m['username'],
        'email' => $m['email'] ?? '',
        'arbitration_restricted' => !empty($m['arbitration_restricted']),
    ], $spaceMembers ?? []), JSON_UNESCAPED_UNICODE) !!};

    const restrictedRefereeEmailsData = {!! json_encode(array_map(fn($u) => [
        'username' => (string) ($u['username'] ?? ''),
        'email' => (string) ($u['email'] ?? ''),
        'normalized_email' => \App\Models\User::normalizeEmail((string) ($u['email'] ?? '')),
    ], $restrictedArbitrationUsers ?? []), JSON_UNESCAPED_UNICODE) !!};
    const restrictedRefereeEmailMap = new Map(restrictedRefereeEmailsData.map((item) => [item.normalized_email, item]));

    function normalizeRefereeEmail(email) {
        const trimmed = String(email || '').trim().toLowerCase();
        const parts = trimmed.split('@');
        if (parts.length !== 2) {
            return trimmed;
        }

        let [local, domain] = parts;
        if (domain === 'gmail.com' || domain === 'googlemail.com') {
            local = local.split('+', 1)[0].replace(/\./g, '');
            domain = 'gmail.com';
        }
        return local + '@' + domain;
    }

    function validateRefereeEmail() {
        if (!emailInput || !emailWarning) {
            return;
        }

        const normalized = normalizeRefereeEmail(emailInput.value);
        const blocked = normalized ? restrictedRefereeEmailMap.get(normalized) : null;
        if (blocked) {
            emailInput.setCustomValidity('Cette adresse email est associée à un compte non autorisé à arbitrer.');
            emailWarning.textContent = 'Compte non autorisé à arbitrer : ' + blocked.email;
            emailWarning.style.display = 'block';
            return;
        }

        emailInput.setCustomValidity('');
        emailWarning.textContent = '';
        emailWarning.style.display = 'none';
    }

    function hideMemberOptions() {
        memberOptions.style.display = 'none';
    }

    function renderMemberOptions(items) {
        if (items.length === 0) {
            memberOptions.innerHTML = '<div class="cell-muted">Aucun membre correspondant.</div>';
            memberOptions.style.display = 'block';
            return;
        }

        memberOptions.innerHTML = items.map((m) => {
            const label = (m.username || '') + (m.email ? ' (' + m.email + ')' : '');
            return '<div class="member-option ' + (m.arbitration_restricted ? 'is-disabled' : '') + '" data-id="' + m.id + '" data-label="' + label.replace(/"/g, '&quot;') + '" style="padding:0.65rem;border-bottom:1px solid var(--gray-light);cursor:' + (m.arbitration_restricted ? 'not-allowed' : 'pointer') + ';opacity:' + (m.arbitration_restricted ? '0.65' : '1') + ';">'
                + (m.arbitration_restricted ? label + ' - Compte non autorisé à arbitrer' : label)
                + '</div>';
        }).join('');

        memberOptions.querySelectorAll('.member-option').forEach((el) => {
            el.addEventListener('click', () => {
                const member = members.find((item) => item.id == el.dataset.id);
                if (!member || member.arbitration_restricted) {
                    return;
                }
                memberHidden.value = el.dataset.id;
                memberSearch.value = el.dataset.label;
                hideMemberOptions();
            });
        });

        memberOptions.style.display = 'block';
    }

    memberSearch.addEventListener('focus', () => {
        renderMemberOptions(members);
    });

    memberSearch.addEventListener('input', () => {
        const query = memberSearch.value.trim().toLowerCase();
        memberHidden.value = '';
        const filtered = query === ''
            ? members
            : members.filter((m) => {
                const label = ((m.username || '') + ' ' + (m.email || '')).toLowerCase();
                return label.includes(query);
            });
        renderMemberOptions(filtered);
    });

    if (emailInput) {
        emailInput.addEventListener('input', validateRefereeEmail);
        emailInput.addEventListener('change', validateRefereeEmail);
        validateRefereeEmail();
    }

    document.addEventListener('click', (event) => {
        if (!event.target.closest('.autocomplete-wrapper')) {
            hideMemberOptions();
        }
    });
})();
</script>

@php
$formatDuration = static function (int $seconds): string {
    $seconds = max(0, $seconds);
    $hours = intdiv($seconds, 3600);
    $minutes = intdiv($seconds % 3600, 60);
    $remainingSeconds = $seconds % 60;

    if ($hours > 0) {
        return sprintf('%dh %02dmin', $hours, $minutes);
    }
    if ($minutes > 0) {
        return sprintf('%dmin %02ds', $minutes, $remainingSeconds);
    }
    return sprintf('%ds', $remainingSeconds);
};
@endphp

@if (!empty($competitionSummary))
<div class="card mb-3">
    <div class="card-header">
        <h3>Bilan de fin de compétition</h3>
    </div>
    <div class="card-body">
        <div class="d-flex gap-1 flex-wrap">
            <span class="badge badge-primary">Parties: {!! (int) $competitionSummary['completed_games'] !!}/{!! (int) $competitionSummary['total_games'] !!}</span>
            <span class="badge badge-info">Manches: {!! (int) $competitionSummary['total_rounds'] !!}</span>
            <span class="badge badge-success">Temps total de jeu: {{ $formatDuration((int) $competitionSummary['total_play_seconds']) }}</span>
            <span class="badge badge-secondary">Joueurs classés: {!! (int) $competitionSummary['player_count'] !!}</span>
            <span class="badge badge-warning">Taux moyen de victoire: {!! (float) $competitionSummary['avg_win_rate'] !!} %</span>
            <span class="badge badge-info">Moyenne manches/joueur: {!! (float) $competitionSummary['avg_rounds_per_player'] !!}</span>
            <span class="badge badge-primary">Moyenne manches gagnées/joueur: {!! (float) $competitionSummary['avg_round_wins_per_player'] !!}</span>
            <span class="badge badge-secondary">Sessions actives: {!! (int) $competitionSummary['sessions_used'] !!}</span>
            <span class="badge badge-secondary">Types de jeu utilisés: {!! (int) $competitionSummary['game_types_used'] !!}</span>
        </div>
    </div>
</div>
@endif

<!-- Classement -->
@if (!empty($rankings))
<div class="card mb-3">
    <div class="card-header">
        <h3>{!! !empty($competitionSummary) ? 'Classement final' : 'Classement' !!}</h3>
    </div>
    <div class="card-body">
        <div class="table-responsive">
            <table class="table">
                <thead>
                    <tr>
                        <th scope="col">#</th>
                        <th scope="col">Joueur</th>
                        <th scope="col">Manches jouées</th>
                        <th scope="col">Manches gagnées</th>
                        <th scope="col">Taux de victoire</th>
                    </tr>
                </thead>
                <tbody>
                    @foreach ($rankings as $i => $r)
                    <tr>
                        <td>
                            @if ($i === 0)🥇
                            @elseif ($i === 1)🥈
                            @elseif ($i === 2)🥉
                            @else{!! $i + 1 !!}
                            @endif
                        </td>
                        <td><strong>{{ $r['name'] }}</strong></td>
                        <td>{!! (int) $r['rounds_played'] !!}</td>
                        <td>{!! (int) $r['rounds_won'] !!}</td>
                        <td>{!! $r['win_rate'] !!} %</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endif

<!-- Parties de la compétition -->
<div class="card mb-3">
    <div class="card-header">
        <h3>Parties ({!! count($games) !!})</h3>
    </div>
    <div class="card-body">
        @if (empty($games))
            <p class="text-muted text-center">Aucune partie enregistrée.</p>
        @else
            <div class="table-responsive">
                <table class="table">
                    <thead>
                        <tr>
                            <th scope="col">Type</th>
                            <th scope="col">Session</th>
                            <th scope="col">Joueurs</th>
                            <th scope="col">Statut</th>
                            <th scope="col">Date</th>
                            <th scope="col"></th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($games as $g)
                        <tr>
                            <td>{{ $g['game_type_name'] }}</td>
                            <td>
                                #{!! (int) $g['session_number'] !!}
                                <span class="text-muted text-small">({{ $g['referee_name'] ?? '' }})</span>
                            </td>
                            <td>{!! (int) $g['player_count'] !!}</td>
                            <td>
                                @php
                                $gStatus = match ($g['status']) {
                                    'pending'     => ['Attente', 'badge-secondary'],
                                    'in_progress' => ['En cours', 'badge-primary'],
                                    'paused'      => ['Pause', 'badge-warning'],
                                    'completed'   => ['Terminée', 'badge-success'],
                                    default       => [$g['status'], ''],
                                };
                                
@endphp
                                <span class="badge {!! $gStatus[1] !!}">{!! $gStatus[0] !!}</span>
                            </td>
                            <td>{!! date('d/m H:i', strtotime($g['created_at'])) !!}</td>
                            <td>
                                <a href="/spaces/{!! $currentSpace['id'] !!}/games/{!! $g['id'] !!}" class="btn btn-sm btn-outline" title="Voir">
                                    <i class="bi bi-eye"></i>
                                </a>
                            </td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
</div>
@endsection
