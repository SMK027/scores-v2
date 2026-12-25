@extends('layouts.main')

@section('content')
<div class="page-header">
    <h1>📬 Nouveau ticket</h1>
</div>

<div class="card">
    <div class="card-body">
        <form method="POST" action="/spaces/{!! $currentSpace['id'] !!}/contact/create">
            {!! csrf_field() !!}

            <div class="form-group">
                <label for="category" class="form-label">Catégorie</label>
                <select name="category" @error('category') aria-invalid="true" @enderror id="category" class="form-control" required>
                    <option value="">— Choisir —</option>
                    @foreach ($categories as $key => $label)
                        <option value="{{ $key }}" @selected(old('category') === $key)>{{ $label }}</option>
                    @endforeach
                </select>
                @error('category')<div class="form-error" role="alert">{{ $message }}</div>@enderror
            </div>

            <div class="form-group">
                <label for="subject" class="form-label">Sujet</label>
                <input type="text" name="subject" @error('subject') aria-invalid="true" @enderror value="{{ old('subject') }}" id="subject" class="form-control" maxlength="255" required>
                @error('subject')<div class="form-error" role="alert">{{ $message }}</div>@enderror
            </div>

            <div class="form-group">
                <label for="body" class="form-label">Message</label>
                <textarea name="body" @error('body') aria-invalid="true" @enderror id="body" class="form-control" rows="6" required>{{ old('body') }}</textarea>
                @error('body')<div class="form-error" role="alert">{{ $message }}</div>@enderror
            </div>

            <div class="d-flex gap-1">
                <button type="submit" class="btn btn-primary">Envoyer</button>
                <a href="/spaces/{!! $currentSpace['id'] !!}/contact" class="btn btn-outline">Annuler</a>
            </div>
        </form>
    </div>
</div>
@endsection
