@extends('exports.layout')

@section('content')
@php $max = \App\Services\Export::PDF_MAX_ROWS; @endphp
<h1>{{ $title }}</h1>
<p class="meta muted">{{ $subtitle }} — {{ count($rows) }} {{ count($rows) > 1 ? 'classés' : 'classé' }}</p>
@if (count($rows) === 0)
    <p>Aucune manche jouée sur cette période.</p>
@else
    <table>
        <thead>
            <tr><th class="num">Rang</th><th>{{ $nameLabel }}</th><th class="num">Manches jouées</th><th class="num">Manches gagnées</th><th class="num">Taux de victoire</th></tr>
        </thead>
        <tbody>
            @foreach (array_slice($rows, 0, $max) as $row)
                <tr>
                    <td class="num">{{ $row['rank'] }}</td>
                    <td>{{ $row['name'] }}</td>
                    <td class="num">{{ number_format((int) $row['played'], 0, ',', ' ') }}</td>
                    <td class="num">{{ number_format((int) $row['won'], 0, ',', ' ') }}</td>
                    <td class="num">{{ number_format((float) $row['rate'], 1, ',', ' ') }} %</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    @if (count($rows) > $max)
        <p class="note muted">Seuls les {{ $max }} premiers sont imprimés : l'export CSV contient la liste complète.</p>
    @endif
@endif
@endsection
