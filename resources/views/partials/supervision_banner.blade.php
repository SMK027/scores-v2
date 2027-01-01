{{-- Mode superviseur permanent actif : rappelé sur toutes les pages d'administration (ouverture depuis /admin). --}}
@if (request()->is('admin', 'admin/*'))
    <x-supervision::permanent-banner :offer="false" />
@endif
