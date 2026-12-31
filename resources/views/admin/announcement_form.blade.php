@extends('layouts.main')

@section('content')
@php
    $a = $announcement ?? [];
    $__val = fn (string $key, $default = '') => old($key, $a[$key] ?? $default);
    $__date = fn (string $key) => old($key, !empty($a[$key]) ? date('Y-m-d\TH:i', strtotime((string) $a[$key])) : '');
    $__checked = fn (string $key, bool $default) => old('_submitted') ? old($key) !== null : (bool) ($a[$key] ?? $default);
@endphp
<div class="page-header">
    <h1>📢 {{ $title }}</h1>
    <a href="/admin/announcements" class="btn btn-outline">← Retour</a>
</div>

<div class="card">
    <div class="card-body">
        <form method="POST" action="{{ $announcement ? '/admin/announcements/' . $announcement['id'] . '/edit' : '/admin/announcements/create' }}">
            {!! csrf_field() !!}
            <input type="hidden" name="_submitted" value="1">

            <div class="form-row">
                <div class="form-group">
                    <label for="type" class="form-label">Type</label>
                    <select id="type" name="type" class="form-control">
                        @foreach ($types as $key => $label)
                            <option value="{{ $key }}" @selected($__val('type', 'info') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="form-group">
                    <label for="audience" class="form-label">Public visé</label>
                    <select id="audience" name="audience" class="form-control">
                        @foreach ($audiences as $key => $label)
                            <option value="{{ $key }}" @selected($__val('audience', 'all') === $key)>{{ $label }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div class="form-group">
                <label for="title" class="form-label">Titre (facultatif)</label>
                <input type="text" id="title" name="title" class="form-control" maxlength="150" value="{{ $__val('title') }}">
            </div>

            <div class="form-group">
                <label for="message" class="form-label">Message</label>
                <textarea id="message" name="message" class="form-control" rows="3" maxlength="2000" required>{{ $__val('message') }}</textarea>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="link_url" class="form-label">Lien (facultatif)</label>
                    <input type="text" id="link_url" name="link_url" class="form-control" maxlength="500"
                           placeholder="/legal ou https://…" value="{{ $__val('link_url') }}">
                </div>
                <div class="form-group">
                    <label for="link_label" class="form-label">Libellé du lien</label>
                    <input type="text" id="link_label" name="link_label" class="form-control" maxlength="100"
                           placeholder="En savoir plus" value="{{ $__val('link_label') }}">
                </div>
            </div>

            <div class="form-row">
                <div class="form-group">
                    <label for="starts_at" class="form-label">Début de diffusion</label>
                    <input type="datetime-local" id="starts_at" name="starts_at" class="form-control" value="{{ $__date('starts_at') }}">
                    <span class="form-hint">Vide : dès l'enregistrement. Heure de Paris.</span>
                </div>
                <div class="form-group">
                    <label for="ends_at" class="form-label">Fin de diffusion</label>
                    <input type="datetime-local" id="ends_at" name="ends_at" class="form-control" value="{{ $__date('ends_at') }}">
                    <span class="form-hint">Vide : jusqu'à désactivation.</span>
                </div>
            </div>

            <div class="form-group">
                <label style="display:flex;align-items:center;gap:.5rem;cursor:pointer;">
                    <input type="checkbox" name="dismissible" value="1" @checked($__checked('dismissible', true))>
                    Les utilisateurs peuvent masquer l'annonce
                </label>
                <label style="display:flex;align-items:center;gap:.5rem;cursor:pointer;margin-top:.5rem;">
                    <input type="checkbox" name="is_active" value="1" @checked($__checked('is_active', true))>
                    Annonce active
                </label>
            </div>

            <button type="submit" class="btn btn-primary">Enregistrer</button>
        </form>
    </div>
</div>
@endsection
