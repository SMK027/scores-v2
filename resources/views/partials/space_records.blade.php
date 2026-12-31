{{-- Records d'un espace (App\Services\SpaceRecords). Paramètre : $records. --}}
@php
    $__fmt = static fn ($v): string => rtrim(rtrim(number_format((float) $v, 2, ',', ' '), '0'), ',');
    $__holder = static fn (?array $r, string $unit = ''): string => $r === null ? '—' : e($r['player']) . ' <span class="text-muted">(' . (is_float($r['value']) ? $__fmt($r['value']) : (int) $r['value']) . $unit . ')</span>';
@endphp
<div class="card mb-3">
    <div class="card-body">
        @if (empty($records['by_type']))
            <p class="text-muted text-center">Aucune partie terminée.</p>
        @else
            <div class="records-highlights mb-2">
                <div class="stat-card">
                    <div class="stat-label">Plus longue série de victoires</div>
                    <div class="records-holder">{!! $__holder($records['space']['longest_streak'], ' parties') !!}</div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Plus de parties gagnées</div>
                    <div class="records-holder">{!! $__holder($records['space']['most_wins']) !!}</div>
                </div>
                <div class="stat-card">
                    <div class="stat-label">Plus de parties jouées</div>
                    <div class="records-holder">{!! $__holder($records['space']['most_games']) !!}</div>
                </div>
            </div>
            <div class="table-responsive">
                <table class="table table-mobile-cards">
                    <thead>
                        <tr>
                            <th scope="col">Type de jeu</th>
                            <th scope="col">Meilleure manche</th>
                            <th scope="col">Meilleure partie</th>
                            <th scope="col">Plus de victoires</th>
                            <th scope="col">Plus longue série</th>
                        </tr>
                    </thead>
                    <tbody>
                        @foreach ($records['by_type'] as $type)
                            <tr>
                                <td data-label="Type de jeu" class="font-bold">{{ $type['name'] }}</td>
                                <td data-label="Meilleure manche">{!! $__holder($type['best_round'], ' pts') !!}</td>
                                <td data-label="Meilleure partie">{!! $__holder($type['best_game'], ' pts') !!}</td>
                                <td data-label="Plus de victoires">{!! $__holder($type['most_wins']) !!}</td>
                                <td data-label="Plus longue série">{!! $__holder($type['longest_streak']) !!}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
            <p class="text-muted text-small mt-1">Meilleur score selon la condition de victoire (le plus bas pour « score le plus bas ») ; pas de record de score pour les types « classement » et « victoire/défaite ».</p>
        @endif
    </div>
</div>
