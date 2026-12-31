@extends('layouts.main')

@section('content')
<div class="page-header">
    <h1>🥇 Records</h1>
    <a href="/spaces/{!! (int) $currentSpace['id'] !!}/stats" class="btn btn-outline">← Statistiques</a>
</div>

@include('partials.space_records', ['records' => $records])

<p class="text-muted text-small">Calculés le {{ format_date($records['computed_at'], 'd/m/Y à H:i') }} ; mis à jour au plus toutes les 10 minutes.</p>
@endsection
