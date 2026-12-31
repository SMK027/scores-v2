@extends('layouts.main')

@section('content')
<div class="auth-container">
    <div class="card">
        <div class="card-body">
            <h2><i class="bi bi-shield-lock" aria-hidden="true"></i> Double authentification</h2>
            @if ($status['keys'] > 0)
                <p class="text-muted">Branchez ou approchez votre clé de sécurité, puis touchez-la.</p>
                <button type="button" class="btn btn-primary btn-block" id="use-key"><i class="bi bi-usb-drive" aria-hidden="true"></i> Utiliser ma clé de sécurité</button>
                <div class="form-error mt-1" id="key-error" role="alert" hidden></div>
                @if ($status['totp'] || $status['recovery_left'] > 0)
                    <p class="text-center text-muted text-small mt-2 mb-2">ou</p>
                @endif
            @endif
            @if ($status['totp'] || $status['recovery_left'] > 0)
                <form method="POST" action="/two-factor">
                    {!! csrf_field() !!}
                    <div class="form-group">
                        <label for="code" class="form-label">{{ $status['totp'] ? 'Code de votre application d\'authentification' : 'Code de secours' }}</label>
                        <input type="text" id="code" name="code" class="form-control" required
                               inputmode="{{ $status['totp'] ? 'numeric' : 'text' }}" autocomplete="one-time-code" maxlength="11"
                               placeholder="{{ $status['totp'] ? '123456' : 'XXXXX-XXXXX' }}" @if ($status['keys'] === 0) autofocus @endif>
                        @if ($status['totp'] && $status['recovery_left'] > 0)
                            <p class="form-text">Téléphone perdu ? Saisissez l'un de vos codes de secours (format XXXXX-XXXXX).</p>
                        @endif
                    </div>
                    <button type="submit" class="btn {{ $status['keys'] > 0 ? 'btn-outline' : 'btn-primary' }} btn-block">Vérifier</button>
                </form>
            @endif
            <p class="text-center text-small mt-2"><a href="/login">← Revenir à la connexion</a></p>
        </div>
    </div>
</div>
@if ($status['keys'] > 0)
    @include('partials.webauthn_js')
    <script>
    (() => {
        const button = document.getElementById('use-key');
        const error = document.getElementById('key-error');
        const run = async () => {
            error.hidden = true;
            if (!ScoresWebAuthn.supported()) {
                error.textContent = 'Ce navigateur ne gère pas les clés de sécurité.';
                error.hidden = false;
                return;
            }
            button.disabled = true;
            try {
                const result = await ScoresWebAuthn.authenticate('/two-factor/key/options', '/two-factor/key');
                window.location.href = result.redirect || '/spaces';
            } catch (e) {
                error.textContent = ScoresWebAuthn.message(e);
                error.hidden = false;
                button.disabled = false;
            }
        };
        button.addEventListener('click', run);
    })();
    </script>
@endif
@endsection
