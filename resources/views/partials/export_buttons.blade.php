{{-- Boutons de téléchargement CSV / PDF. Paramètres : $url (sans format), $query (tableau, facultatif), $size (classe btn-sm, facultatif). --}}
@php $qs = !empty($query) ? '?' . http_build_query($query) : ''; @endphp
<a href="{{ $url }}/csv{{ $qs }}" class="btn btn-outline {{ $size ?? '' }}" download title="Télécharger au format CSV (tableur)"><i class="bi bi-filetype-csv" aria-hidden="true"></i> CSV</a>
<a href="{{ $url }}/pdf{{ $qs }}" class="btn btn-outline {{ $size ?? '' }}" download title="Télécharger au format PDF"><i class="bi bi-filetype-pdf" aria-hidden="true"></i> PDF</a>
