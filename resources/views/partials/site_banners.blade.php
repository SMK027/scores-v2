{{-- Bandeaux globaux du site : maintenance (en cours pour le staff, programmée pour tous) puis annonces. --}}
@php
    $__maintenance = \App\Support\Maintenance::state();
    $__authUser = auth()->user();
    $__announcements = \App\Models\Announcement::visibleFor($__authUser instanceof \App\Models\User ? $__authUser : null);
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
@foreach ($__announcements as $a)
    @include('partials.announcement_banner', ['a' => $a])
@endforeach
</div>
@if ($__announcements)
<script>
(function () {
    // Annonces fermées : mémorisées dans le navigateur (une annonce modifiée change de clé et réapparaît).
    var KEY = 'scores.dismissedBanners';
    var dismissed;
    try { dismissed = JSON.parse(localStorage.getItem(KEY) || '[]'); } catch (e) { dismissed = []; }
    if (!Array.isArray(dismissed)) dismissed = [];
    document.querySelectorAll('[data-banner-key]').forEach(function (banner) {
        var key = banner.getAttribute('data-banner-key');
        if (dismissed.indexOf(key) !== -1) { banner.hidden = true; return; }
        var close = banner.querySelector('[data-banner-close]');
        if (!close) return;
        close.addEventListener('click', function () {
            banner.hidden = true;
            dismissed.push(key);
            try { localStorage.setItem(KEY, JSON.stringify(dismissed.slice(-50))); } catch (e) {}
        });
    });
})();
</script>
@endif
