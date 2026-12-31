@extends('layouts.main')

@section('content')
<div class="auth-container">
    <div class="card">
        <div class="card-body">
            <h2>Connexion</h2>
            <form method="POST" action="/login">
                {!! csrf_field() !!}
                <div class="form-group">
                    <label for="email" class="form-label">Adresse email</label>
                    <input type="email" id="email" name="email" @error('email') aria-invalid="true" @enderror value="{{ old('email') }}" class="form-control"
                           placeholder="votre@email.com" required autofocus>
                    @error('email')<div class="form-error" role="alert">{{ $message }}</div>@enderror
                </div>
                <div class="form-group">
                    <label for="password" class="form-label">Mot de passe</label>
                    <div class="password-wrapper">
                        <input type="password" id="password" name="password" class="form-control"
                               placeholder="Votre mot de passe" required>
                        <button type="button" class="btn-toggle-password" data-target="password" title="Afficher le mot de passe">
                            <i class="bi bi-eye"></i>
                        </button>
                    </div>
                    <div style="text-align: right; margin-top: 0.25rem;">
                        <a href="/forgot-password" class="text-small" style="color: var(--primary, #4361ee);">Mot de passe oublié ?</a>
                    </div>
                </div>
                <div class="form-group">
                    <label class="form-check">
                        <input type="checkbox" name="remember_me" value="1">
                        <span>Se souvenir de moi pendant 7 jours</span>
                    </label>
                </div>
                <div class="form-group">
                    <button type="submit" class="btn btn-primary btn-block">Se connecter</button>
                </div>
            </form>
            <p class="text-center text-muted text-small mt-2">
                @if (feature_enabled('registration'))
                Pas encore de compte ? <a href="/register">Créer un compte</a>
                @endif
            </p>
        </div>
    </div>
</div>
@endsection
