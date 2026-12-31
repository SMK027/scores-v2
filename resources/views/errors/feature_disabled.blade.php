@extends('layouts.main')

@section('content')
<div class="card" style="max-width:640px;margin:2rem auto;text-align:center;">
    <div class="card-body">
        <div style="font-size:2.5rem;" aria-hidden="true">🔒</div>
        <h1 style="font-size:1.4rem;margin:.5rem 0;">Fonctionnalité désactivée</h1>
        <p class="text-muted">{{ $message }}</p>
        <a href="{{ $backUrl }}" class="btn btn-primary mt-1">Retour</a>
    </div>
</div>
@endsection
