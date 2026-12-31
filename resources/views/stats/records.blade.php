@extends('layouts.main')

@section('content')
<div class="page-header">
    <h1>🥇 Records</h1>
    <div class="d-flex gap-1 flex-wrap align-center">
        @include('partials.season_select', ['path' => '/spaces/' . (int) $currentSpace['id'] . '/records'])
        <a href="/spaces/{!! (int) $currentSpace['id'] !!}/stats" class="btn btn-outline">← Statistiques</a>
    </div>
</div>
@if ($selectedSeason)
    <p class="text-muted">Saison <strong>{{ $selectedSeason['name'] }}</strong> : du {{ format_date($selectedSeason['starts_on'], 'd/m/Y') }} au {{ format_date($selectedSeason['ends_on'], 'd/m/Y') }}.</p>
@endif

@include('partials.space_records', ['records' => $records])

<p class="text-muted text-small">Calculés le {{ format_date($records['computed_at'], 'd/m/Y à H:i') }} ; mis à jour au plus toutes les 10 minutes.</p>
@endsection
