@extends('layouts.main')

@section('content')
<div class="page-header">
    <h1>Modifier mon profil</h1>
    <a href="/profile" class="btn btn-outline">Annuler</a>
</div>

<div class="card">
    <div class="card-body">
        <form method="POST" action="/profile/edit" enctype="multipart/form-data">
            {!! csrf_field() !!}

            <div class="form-group">
                <label for="avatarInput" class="form-label">Photo de profil</label>
                <div class="profile-header mb-2">
                    @if (!empty($user['avatar']))
                        <img src="{{ $user['avatar'] }}" alt="Avatar" class="profile-avatar" id="avatarPreview">
                    @else
                        <img src="" alt="Avatar" class="profile-avatar" id="avatarPreview" style="display:none;">
                        <div class="profile-avatar" id="avatarPlaceholder">👤</div>
                    @endif
                </div>
                @if (feature_enabled('avatar_upload'))
                <input type="file" id="avatarInput" name="avatar" class="form-control"
                       accept="image/jpeg,image/png,image/gif,image/webp">
                <span class="form-hint">JPG, PNG, GIF ou WebP. Max 5 Mo.</span>
                @else
                <span class="form-hint">L'envoi de nouvelles photos de profil est temporairement désactivé.</span>
                @endif
                @if (!empty($user['avatar']))
                    <label style="display:flex;align-items:center;gap:0.6rem;cursor:pointer;margin-top:0.5rem;">
                        <input type="checkbox" name="remove_avatar" value="1">
                        Supprimer ma photo de profil actuelle
                    </label>
                @endif
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="username" class="form-label">Nom d'utilisateur</label>
                    <input type="text" id="username" name="username" class="form-control"
                           value="{{ $user['username'] }}" required minlength="3" maxlength="50">
                </div>
                <div class="form-group">
                    <label for="email" class="form-label">Adresse email</label>
                    <input type="email" id="email" name="email" class="form-control"
                           value="{{ $user['email'] }}" required>
                </div>
            </div>

            <div class="form-group">
                <label for="bio" class="form-label">Biographie</label>
                <textarea id="bio" name="bio" class="form-control" rows="4"
                          placeholder="Présentez-vous en quelques mots...">{{ $user['bio'] ?? '' }}</textarea>
            </div>

            <hr style="margin: 1.5rem 0; border: none; border-top: 1px solid var(--gray-light);">

            <h3>Confidentialité</h3>
            <div class="form-group">
                <label style="display:flex;align-items:center;gap:0.6rem;cursor:pointer;">
                    <input type="checkbox" name="show_win_rate_public" value="1"
                           {!! !empty($user['show_win_rate_public']) ? 'checked' : '' !!}>
                    Afficher le détail de mes statistiques par espace
                </label>
                <span class="form-hint">Si décoché, votre taux de victoire global restera visible mais le détail par espace (noms des espaces et taux individuels) sera masqué sur votre profil public.</span>
            </div>

            <hr style="margin: 1.5rem 0; border: none; border-top: 1px solid var(--gray-light);">

            <h3>Changer le mot de passe</h3>
            <p class="text-muted text-small mb-2">Laissez vide si vous ne souhaitez pas changer votre mot de passe.</p>

            <div class="form-group">
                <label for="current_password" class="form-label">Mot de passe actuel</label>
                <div class="password-wrapper">
                    <input type="password" id="current_password" name="current_password" class="form-control"
                           placeholder="Votre mot de passe actuel">
                    <button type="button" class="btn-toggle-password" data-target="current_password" title="Afficher le mot de passe">
                        <i class="bi bi-eye"></i>
                    </button>
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="new_password" class="form-label">Nouveau mot de passe</label>
                    <div class="password-wrapper">
                        <input type="password" id="new_password" name="new_password" class="form-control"
                               placeholder="Saisissez un nouveau mot de passe">
                        <button type="button" class="btn-toggle-password" data-target="new_password" title="Afficher le mot de passe">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                    <span class="form-hint">{{ $policySummary ?? '' }}</span>
                    <div id="passwordChecklist" class="password-checklist" style="margin-top:0.5rem;font-size:0.85rem;"></div>
                </div>
                <div class="form-group">
                    <label for="new_password_confirm" class="form-label">Confirmer</label>
                    <div class="password-wrapper">
                        <input type="password" id="new_password_confirm" name="new_password_confirm" class="form-control"
                               placeholder="Répétez le mot de passe">
                        <button type="button" class="btn-toggle-password" data-target="new_password_confirm" title="Afficher le mot de passe">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                    <div id="passwordMatchHint" style="font-size:0.85rem;margin-top:0.25rem;"></div>
                </div>
            </div>

            <div class="form-group">
                <button type="submit" class="btn btn-primary">Enregistrer les modifications</button>
            </div>
        </form>
    </div>
</div>

<div class="card mt-3" style="border-color:#ef4444;">
    <div class="card-body">
        <h3 style="color:#b91c1c;">Suppression de compte</h3>
        <p class="text-muted">
            Cette action lance la procédure de droit à l'oubli:
            le compte est désactivé immédiatement, puis anonymisé automatiquement après 15 jours.
        </p>
        <form method="POST" action="/profile/delete-request">
            {!! csrf_field() !!}

            <div class="form-group">
                <label for="current_password_delete" class="form-label">Mot de passe actuel (confirmation)</label>
                <div class="password-wrapper">
                    <input type="password" id="current_password_delete" name="current_password_delete" class="form-control"
                           placeholder="Saisissez votre mot de passe actuel" required>
                    <button type="button" class="btn-toggle-password" data-target="current_password_delete" title="Afficher le mot de passe">
                        <i class="bi bi-eye"></i>
                    </button>
                </div>
            </div>

            <div class="form-group">
                <label style="display:flex;align-items:center;gap:0.6rem;cursor:pointer;">
                    <input type="checkbox" name="confirm_delete_account" value="1" required>
                    Je confirme demander la suppression de mon compte
                </label>
            </div>

            <button type="submit" class="btn btn-danger"
                    data-confirm="Confirmer la demande de suppression de compte ? Cette action désactivera immédiatement l'accès.">
                Demander la suppression de mon compte
            </button>
        </form>
    </div>
</div>

<script>
(function() {
    var policy = {!! $policyJson ?? '{}' !!};
    var pwField = document.getElementById('new_password');
    var confirmField = document.getElementById('new_password_confirm');
    var checklist = document.getElementById('passwordChecklist');
    var matchHint = document.getElementById('passwordMatchHint');

    function checkPolicy() {
        if (!pwField || !checklist) return;
        var pw = pwField.value;
        if (pw.length === 0) { checklist.innerHTML = ''; return; }
        var items = [];

        items.push({ok: pw.length >= (policy.min_length || 8), text: (policy.min_length || 8) + ' caractères minimum'});
        if (policy.require_lowercase) items.push({ok: /[a-z]/.test(pw), text: '1 minuscule'});
        if (policy.require_uppercase) items.push({ok: /[A-Z]/.test(pw), text: '1 majuscule'});
        if (policy.require_digit)     items.push({ok: /[0-9]/.test(pw), text: '1 chiffre'});
        if (policy.require_special)   items.push({ok: /[^a-zA-Z0-9]/.test(pw), text: '1 caractère spécial'});

        checklist.innerHTML = items.map(function(i) {
            var color = i.ok ? '#16a34a' : '#dc2626';
            var icon = i.ok ? '✓' : '✗';
            return '<div style="color:' + color + '">' + icon + ' ' + i.text + '</div>';
        }).join('');
    }

    function checkMatch() {
        if (!confirmField || !matchHint) return;
        var pw = pwField.value;
        var confirm = confirmField.value;
        if (confirm.length === 0 || pw.length === 0) {
            matchHint.innerHTML = '';
        } else if (pw === confirm) {
            matchHint.innerHTML = '<span style="color:#16a34a">✓ Les mots de passe correspondent</span>';
        } else {
            matchHint.innerHTML = '<span style="color:#dc2626">✗ Les mots de passe ne correspondent pas</span>';
        }
    }

    if (pwField) {
        pwField.addEventListener('input', function() { checkPolicy(); checkMatch(); });
        checkPolicy();
    }
    if (confirmField) {
        confirmField.addEventListener('input', checkMatch);
    }
})();
</script>
@endsection
