{{-- Bandeaux globaux du site : maintenance (en cours pour le staff, programmée pour tous). --}}
@php
    $__maintenance = \App\Support\Maintenance::state();
@endphp
<div class="site-banners">
@if ($__maintenance['active'])
    <div class="site-banner site-banner-danger" role="status">
        <div class="container site-banner-inner">
            <span aria-hidden="true">🛠️</span>
            <span><strong>Mode maintenance actif</strong> — le site est fermé au public ; vous naviguez en tant que staff.</span>
            @if (in_array(current_global_role(), ['superadmin', 'admin'], true))
                <a href="/admin/maintenance" class="site-banner-link">Gérer</a>
            @endif
        </div>
    </div>
@elseif ($__maintenance['scheduled'])
    <div class="site-banner site-banner-warning" role="status">
        <div class="container site-banner-inner">
            <span aria-hidden="true">🛠️</span>
            <span>
                <strong>Maintenance prévue le {{ \App\Support\Maintenance::startsAt()->format('d/m/Y à H:i') }}</strong>
                @if (\App\Support\Maintenance::endsAt())
                    (retour estimé {{ \App\Support\Maintenance::endsAt()->format('d/m/Y à H:i') }})
                @endif
                — le site sera temporairement indisponible.
            </span>
        </div>
    </div>
@endif
</div>
