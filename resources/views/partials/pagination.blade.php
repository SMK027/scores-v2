{{--
    Pagination fenêtrée : première, précédente, pages autour de la courante, dernière, suivante.
    Paramètres : $pagination (page, lastPage), $path (ex. /admin/logs), $query (paramètres conservés).
    Afficher un lien par page devenait ingérable au-delà de quelques centaines de pages.
--}}
@php
    $__page = (int) ($pagination['page'] ?? 1);
    $__last = (int) ($pagination['lastPage'] ?? 1);
    $__query = array_filter($query ?? [], static fn ($v): bool => $v !== null && $v !== '');
    $__url = static fn (int $p): string => $path . '?' . http_build_query(array_merge($__query, ['page' => $p]));
    $__pages = array_unique(array_filter(
        [1, $__page - 2, $__page - 1, $__page, $__page + 1, $__page + 2, $__last],
        static fn (int $p): bool => $p >= 1 && $p <= $__last
    ));
    sort($__pages);
@endphp
@if ($__last > 1)
    <nav class="pagination" aria-label="Pagination">
        @if ($__page > 1)
            <a href="{{ $__url($__page - 1) }}" rel="prev" aria-label="Page précédente">‹</a>
        @endif
        @php $__prev = 0; @endphp
        @foreach ($__pages as $__p)
            @if ($__p - $__prev > 1)
                <span class="pagination-gap" aria-hidden="true">…</span>
            @endif
            @if ($__p === $__page)
                <span class="active" aria-current="page">{{ $__p }}</span>
            @else
                <a href="{{ $__url($__p) }}">{{ $__p }}</a>
            @endif
            @php $__prev = $__p; @endphp
        @endforeach
        @if ($__page < $__last)
            <a href="{{ $__url($__page + 1) }}" rel="next" aria-label="Page suivante">›</a>
        @endif
    </nav>
@endif
