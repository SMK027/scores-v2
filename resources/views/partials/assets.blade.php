{{-- Feuilles de style et scripts compilés par Vite (npm run build / npm run dev).
     Sans manifeste ni serveur de dev, la page reste servie sans assets plutôt que de lever une exception
     (utile pour la page d'erreur). --}}
@include('partials.live')
@if (\Illuminate\Support\Facades\Vite::isRunningHot() || is_file(public_path('build/manifest.json')))
    @vite(['resources/css/app.css', 'resources/js/app.js'])
@endif
