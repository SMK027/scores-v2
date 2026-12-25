{{-- Messages flash --}}
@php($flash = session()->pull('flash'))
@if ($flash)
<div class="alert alert-{{ $flash['type'] }}" role="{{ in_array($flash['type'], ['danger', 'warning'], true) ? 'alert' : 'status' }}">
    <span>{{ $flash['message'] }}</span>
    <button type="button" class="alert-close" aria-label="Fermer le message" onclick="this.parentElement.remove()"><span aria-hidden="true">&times;</span></button>
</div>
@endif
