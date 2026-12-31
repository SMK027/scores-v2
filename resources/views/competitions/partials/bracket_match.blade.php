{{-- Carte d'un match de tableau. Variables héritées : $match, $base, $isStaff, $closed, $stateLabels. --}}
@php
    [$stateText, $stateClass] = $stateLabels[$match['state']] ?? ['', ''];
    $canEdit = $isStaff && !$closed && $match['state'] !== 'bye';
@endphp
<article class="bracket-match bracket-match-{{ $match['state'] }}" id="match-{{ (int) $match['id'] }}">
    <header class="bracket-match-head">
        <span class="badge {{ $stateClass }}">{{ $stateText }}</span>
        @if ($match['game_id'] !== null)
            <a href="/spaces/{{ (int) $currentSpace['id'] }}/games/{{ (int) $match['game_id'] }}" class="text-small">Voir la partie</a>
        @endif
    </header>
    @foreach ([1, 2] as $slot)
        @continue($match['state'] === 'bye' && $match["player{$slot}_id"] === null)
        @php
            $pid = $match["player{$slot}_id"];
            $isWinner = $pid !== null && $match['winner_id'] !== null && (int) $match['winner_id'] === (int) $pid;
            $isLoser = $pid !== null && $match['winner_id'] !== null && !$isWinner;
        @endphp
        <div class="bracket-side {{ $isWinner ? 'is-winner' : '' }} {{ $isLoser ? 'is-loser' : '' }}">
            <span class="bracket-seed">{{ $match["seed{$slot}"] ?? '' }}</span>
            <span class="bracket-name">
                @if ($pid !== null)
                    {{ $match["player{$slot}_name"] }}
                @elseif ($match['state'] === 'bye')
                    <span class="text-muted">Exempt</span>
                @else
                    <span class="text-muted">À déterminer</span>
                @endif
            </span>
            <span class="bracket-score">
                @if ($match["score{$slot}"] !== null)
                    {{ rtrim(rtrim(number_format((float) $match["score{$slot}"], 2, ',', ''), '0'), ',') }}
                @endif
                @if ($isWinner)<i class="bi bi-check-circle-fill" aria-label="Vainqueur"></i>@endif
            </span>
        </div>
    @endforeach
    @if ($canEdit && $match['player1_id'] !== null && $match['player2_id'] !== null)
        <div class="bracket-actions">
            @if ($match['state'] === 'ready')
                <form method="POST" action="{{ $base }}/bracket/matches/{{ (int) $match['id'] }}/start">
                    {!! csrf_field() !!}
                    <button type="submit" class="btn btn-sm btn-primary">Lancer la partie</button>
                </form>
            @endif
            <details class="bracket-manual">
                <summary class="text-small">{{ $match['winner_id'] === null ? 'Désigner le vainqueur' : 'Corriger' }}</summary>
                <form method="POST" action="{{ $base }}/bracket/matches/{{ (int) $match['id'] }}/winner" class="d-flex gap-1 flex-wrap">
                    {!! csrf_field() !!}
                    @foreach ([1, 2] as $slot)
                        <button type="submit" name="player_id" value="{{ (int) $match["player{$slot}_id"] }}" class="btn btn-sm btn-outline">{{ $match["player{$slot}_name"] }}</button>
                    @endforeach
                    @if ($match['winner_id'] !== null)
                        <button type="submit" name="player_id" value="0" class="btn btn-sm btn-outline-danger" data-confirm="Annuler le résultat de ce match ?">Annuler le résultat</button>
                    @endif
                </form>
            </details>
        </div>
    @endif
</article>
