{{-- Messages flash --}}
@php($flash = session()->pull('flash'))
@if ($flash)
<div class="alert alert-{{ $flash['type'] }}">
    <span>{{ $flash['message'] }}</span>
    <button class="alert-close" onclick="this.parentElement.remove()">&times;</button>
</div>
@endif
