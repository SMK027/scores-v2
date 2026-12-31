{{-- Bandeau d'une annonce. $a : ligne announcements ; $preview : aperçu (administration), sans fermeture mémorisée. --}}
@php
    $__style = \App\Models\Announcement::TYPE_STYLES[$a['type']] ?? 'info';
    $__icon = \App\Models\Announcement::TYPE_ICONS[$a['type']] ?? 'ℹ️';
    $__preview = $preview ?? false;
@endphp
<div class="site-banner site-banner-{{ $__style }}" role="{{ $a['type'] === 'maintenance' || $a['type'] === 'warning' ? 'alert' : 'status' }}"
     @if (!$__preview && $a['dismissible']) data-banner-key="{{ \App\Models\Announcement::dismissKey($a) }}" @endif>
    <div class="{{ $__preview ? '' : 'container ' }}site-banner-inner">
        <span aria-hidden="true">{{ $__icon }}</span>
        <div class="site-banner-body">
            @if (!empty($a['title']))<strong>{{ $a['title'] }}</strong>@endif
            <p>{{ $a['message'] }}</p>
        </div>
        @if (!empty($a['link_url']))
            <a href="{{ $a['link_url'] }}" class="site-banner-link"
               @if (str_starts_with($a['link_url'], 'http')) target="_blank" rel="noopener noreferrer" @endif>{{ $a['link_label'] ?: 'En savoir plus' }}</a>
        @endif
        @if ($a['dismissible'])
            <button type="button" class="site-banner-close" data-banner-close aria-label="Masquer cette annonce" @if ($__preview) disabled @endif>×</button>
        @endif
    </div>
</div>
