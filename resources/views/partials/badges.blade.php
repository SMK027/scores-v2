{{-- Badges d'un compte (App\Services\Badges). Paramètre : $badges (liste). --}}
<div class="card mt-3">
    <div class="card-header"><h3>Badges</h3></div>
    <div class="card-body">
        <ul class="badge-grid" role="list">
            @foreach ($badges as $badge)
                <li class="badge-tile {{ $badge['tier'] ? 'badge-tile-' . $badge['tier'] : 'badge-tile-locked' }}">
                    <i class="bi bi-{{ $badge['icon'] }} badge-tile-icon" aria-hidden="true"></i>
                    <div class="badge-tile-body">
                        <span class="badge-tile-title">{{ $badge['label'] }}</span>
                        <span class="badge-tile-tier">{{ $badge['tier_label'] ?? 'À débloquer' }}</span>
                        <span class="badge-tile-desc text-muted text-small">
                            {{ $badge['tier'] ? $badge['description'] : 'Objectif : ' . $badge['description'] }}
                            @if ($badge['next'] !== null)
                                · {{ $badge['value'] }} / {{ $badge['next'] }}
                            @endif
                        </span>
                    </div>
                </li>
            @endforeach
        </ul>
    </div>
</div>
