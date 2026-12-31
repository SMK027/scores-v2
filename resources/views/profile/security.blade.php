@extends('layouts.main')

@section('content')
@php $enabled = $status['totp'] || $status['keys'] > 0; @endphp
<div class="page-header">
    <div>
        <h1><i class="bi bi-shield-lock" aria-hidden="true"></i> Sécurité du compte</h1>
        <p class="text-muted text-small">Double authentification : en plus du mot de passe, un code de votre téléphone ou une clé de sécurité est demandé à la connexion.</p>
    </div>
    <a href="/profile" class="btn btn-outline">← Mon profil</a>
</div>

@if ($required && !$enabled)
    <div class="alert alert-warning" role="alert"><strong>Obligatoire pour votre rôle.</strong> Activez une application d'authentification ou une clé de sécurité : le reste du site est inaccessible en attendant.</div>
@endif

<div class="security-status card mb-3">
    <div class="card-body d-flex align-center gap-1 flex-wrap">
        <span class="badge {{ $enabled ? 'badge-success' : 'badge-secondary' }}">{{ $enabled ? 'Activée' : 'Désactivée' }}</span>
        <span>
            @if ($enabled)
                {{ collect([$status['totp'] ? 'application d\'authentification' : null, $status['keys'] > 0 ? $status['keys'] . ' clé' . ($status['keys'] > 1 ? 's' : '') . ' de sécurité' : null])->filter()->implode(' et ') }}
                — {{ $status['recovery_left'] }} code{{ $status['recovery_left'] > 1 ? 's' : '' }} de secours restant{{ $status['recovery_left'] > 1 ? 's' : '' }}
            @else
                La connexion ne demande que votre mot de passe.
            @endif
        </span>
    </div>
</div>

@if (!empty($recoveryCodes))
    <div class="card mb-3 security-codes" id="recovery">
        <div class="card-header"><h3>Vos codes de secours</h3></div>
        <div class="card-body">
            <div class="alert alert-warning">Notez-les ou imprimez-les maintenant : ils ne seront plus affichés. Chaque code sert une seule fois si vous perdez votre téléphone ou votre clé.</div>
            <ul class="security-code-list">
                @foreach ($recoveryCodes as $code)
                    <li><code>{{ $code }}</code></li>
                @endforeach
            </ul>
            <button type="button" class="btn btn-outline btn-sm" id="copy-codes" data-codes="{{ implode("\n", $recoveryCodes) }}"><i class="bi bi-clipboard" aria-hidden="true"></i> Copier</button>
            <button type="button" class="btn btn-outline btn-sm" onclick="window.print()"><i class="bi bi-printer" aria-hidden="true"></i> Imprimer</button>
        </div>
    </div>
@endif

<div class="card mb-3" id="totp">
    <div class="card-header"><h3><i class="bi bi-phone" aria-hidden="true"></i> Application d'authentification</h3></div>
    <div class="card-body">
        @if ($status['totp'])
            <p>Activée. À la connexion, saisissez le code à 6 chiffres affiché par l'application.</p>
            <form method="POST" action="/profile/security/totp/disable" class="security-inline-form">
                {!! csrf_field() !!}
                <label for="totp-password" class="sr-only">Mot de passe</label>
                <input type="password" id="totp-password" name="password" class="form-control" placeholder="Mot de passe" required autocomplete="current-password">
                <button type="submit" class="btn btn-outline-danger" data-confirm="Désactiver l'application d'authentification ?">Désactiver</button>
            </form>
        @elseif ($setup)
            <ol class="security-steps">
                <li>Ouvrez une application d'authentification (Google Authenticator, Microsoft Authenticator, Aegis, 1Password…) et scannez ce QR code.</li>
            </ol>
            <div class="security-setup">
                <div class="security-qr" role="img" aria-label="QR code de configuration">{!! $setup['qr'] !!}</div>
                <div>
                    <p class="text-small text-muted mb-1">Impossible de scanner ? Saisissez cette clé dans l'application :</p>
                    <p><code class="security-secret">{{ $setup['secret'] }}</code></p>
                    <form method="POST" action="/profile/security/totp">
                        {!! csrf_field() !!}
                        <div class="form-group">
                            <label for="totp-code" class="form-label">2. Code affiché par l'application</label>
                            <input type="text" id="totp-code" name="code" class="form-control" inputmode="numeric" autocomplete="one-time-code"
                                   pattern="[0-9 ]{6,7}" maxlength="7" placeholder="123456" required autofocus>
                        </div>
                        <button type="submit" class="btn btn-primary">Activer</button>
                        <a href="/profile/security" class="btn btn-outline">Annuler</a>
                    </form>
                </div>
            </div>
        @else
            <p>Un code temporaire généré par votre téléphone, sans connexion ni SMS.</p>
            <a href="/profile/security?setup=totp#totp" class="btn btn-primary">Configurer</a>
        @endif
    </div>
</div>

<div class="card mb-3" id="keys">
    <div class="card-header"><h3><i class="bi bi-usb-drive" aria-hidden="true"></i> Clés de sécurité</h3></div>
    <div class="card-body">
        <p>Clé physique (YubiKey, Titan…) ou clé d'accès de votre téléphone ou ordinateur, à toucher lors de la connexion.</p>
        @if (count($keys) > 0)
            <ul class="security-key-list">
                @foreach ($keys as $key)
                    <li>
                        <div>
                            <strong>{{ $key['name'] }}</strong>
                            <span class="security-key-meta text-muted text-small">Ajoutée le {{ date('d/m/Y', strtotime((string) $key['created_at'])) }}{{ $key['last_used_at'] ? ' — utilisée le ' . date('d/m/Y à H:i', strtotime((string) $key['last_used_at'])) : '' }}</span>
                        </div>
                        <form method="POST" action="/profile/security/keys/{{ (int) $key['id'] }}/delete" class="security-inline-form">
                            {!! csrf_field() !!}
                            <label for="key-password-{{ (int) $key['id'] }}" class="sr-only">Mot de passe</label>
                            <input type="password" id="key-password-{{ (int) $key['id'] }}" name="password" class="form-control" placeholder="Mot de passe" required autocomplete="current-password">
                            <button type="submit" class="btn btn-outline-danger btn-sm" data-confirm="Retirer la clé « {{ $key['name'] }} » ?">Retirer</button>
                        </form>
                    </li>
                @endforeach
            </ul>
        @endif
        <form id="add-key" class="security-inline-form">
            <label for="key-name" class="sr-only">Nom de la clé</label>
            <input type="text" id="key-name" class="form-control" maxlength="60" placeholder="Nom (ex. YubiKey bleue)">
            <button type="submit" class="btn btn-primary">Ajouter une clé</button>
        </form>
        <div class="form-error mt-1" id="key-error" role="alert" hidden></div>
    </div>
</div>

@if ($enabled)
    <div class="card mb-3">
        <div class="card-header"><h3><i class="bi bi-key" aria-hidden="true"></i> Codes de secours</h3></div>
        <div class="card-body">
            <p>{{ $status['recovery_left'] }} code{{ $status['recovery_left'] > 1 ? 's' : '' }} restant{{ $status['recovery_left'] > 1 ? 's' : '' }}. En générer de nouveaux invalide les anciens.</p>
            <form method="POST" action="/profile/security/recovery" class="security-inline-form">
                {!! csrf_field() !!}
                <label for="recovery-password" class="sr-only">Mot de passe</label>
                <input type="password" id="recovery-password" name="password" class="form-control" placeholder="Mot de passe" required autocomplete="current-password">
                <button type="submit" class="btn btn-outline">Générer de nouveaux codes</button>
            </form>
        </div>
    </div>
@endif

@include('partials.webauthn_js')
<script>
(() => {
    const copy = document.getElementById('copy-codes');
    if (copy) {
        copy.addEventListener('click', async () => {
            await navigator.clipboard.writeText(copy.dataset.codes);
            copy.textContent = 'Copié ✓';
        });
    }
    const form = document.getElementById('add-key');
    const error = document.getElementById('key-error');
    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        error.hidden = true;
        if (!ScoresWebAuthn.supported()) {
            error.textContent = 'Ce navigateur ne gère pas les clés de sécurité.';
            error.hidden = false;
            return;
        }
        const button = form.querySelector('button');
        button.disabled = true;
        try {
            await ScoresWebAuthn.register('/profile/security/keys/options', '/profile/security/keys', document.getElementById('key-name').value);
            window.location.href = '/profile/security#keys';
            window.location.reload();
        } catch (e) {
            error.textContent = ScoresWebAuthn.message(e);
            error.hidden = false;
            button.disabled = false;
        }
    });
})();
</script>
@endsection
