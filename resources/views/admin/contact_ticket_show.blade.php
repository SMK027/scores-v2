@extends('layouts.main')

@section('content')
@php
    $statusBadge = match ($ticket['status']) {
        'open'        => 'badge-success',
        'in_progress' => 'badge-warning',
        'closed'      => 'badge-secondary',
        default       => '',
    };
@endphp

<div class="page-header">
    <h1>📬 Ticket #{!! $ticket['id'] !!}</h1>
    <a href="/admin/contact" class="btn btn-outline">← Retour</a>
</div>

<div class="ticket-admin-grid mb-3">
<div class="card">
    <div class="card-body">
        <div class="d-flex gap-1 flex-wrap mb-2">
            <div><strong>Espace :</strong> {{ $ticket['space_name'] }}</div>
            <div><strong>Auteur :</strong> {{ $ticket['author_username'] }}</div>
        </div>
        <p><strong>Sujet :</strong> {{ $ticket['subject'] }}</p>
        <p><strong>Statut :</strong> <span class="badge {!! $statusBadge !!}">{{ \App\Models\ContactTicket::statusLabel($ticket['status']) }}</span></p>
        <p><strong>Créé le :</strong> {!! date('d/m/Y H:i', strtotime($ticket['created_at'])) !!}</p>
        @if ($ticket['assigned_at'])
            <p class="text-muted text-small">Assigné à {{ $ticket['assignee_username'] ?? '—' }} le {{ date('d/m/Y H:i', strtotime($ticket['assigned_at'])) }}</p>
        @endif

        <!-- Modifier le statut -->
        <form method="POST" action="/admin/contact/{!! $ticket['id'] !!}/status" class="d-flex gap-1 align-center mt-2">
            {!! csrf_field() !!}
            <label for="status" class="sr-only">Statut</label>
            <select name="status" id="status" class="form-control w-auto">
                @foreach ($statuses as $key => $label)
                    <option value="{{ $key }}" {!! $ticket['status'] === $key ? 'selected' : '' !!}>{{ $label }}</option>
                @endforeach
            </select>
            <button type="submit" class="btn btn-sm btn-outline">Mettre à jour</button>
        </form>
    </div>
</div>

<div class="card">
    <div class="card-header"><h3>Tri</h3></div>
    <div class="card-body">
        <form method="POST" action="/admin/contact/{!! $ticket['id'] !!}/triage">
            {!! csrf_field() !!}
            <div class="form-group">
                <label for="category" class="form-label">Catégorie</label>
                <select name="category" id="category" class="form-control">
                    @foreach ($categories as $key => $label)
                        <option value="{{ $key }}" @selected($ticket['category'] === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <label for="priority" class="form-label">Priorité</label>
                <select name="priority" id="priority" class="form-control">
                    @foreach ($priorities as $key => $label)
                        <option value="{{ $key }}" @selected($ticket['priority'] === $key)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>
            <div class="form-group">
                <label for="assigned_to" class="form-label">Responsable</label>
                <select name="assigned_to" id="assigned_to" class="form-control">
                    <option value="">— Personne —</option>
                    @foreach ($staff as $id => $name)
                        <option value="{{ $id }}" @selected((int) $ticket['assigned_to'] === (int) $id)>{{ $name }}</option>
                    @endforeach
                </select>
            </div>
            @if ($tags)
            <fieldset class="form-group">
                <legend class="form-label">Étiquettes</legend>
                <div class="ticket-tags">
                    @foreach ($tags as $tag)
                        <label class="ticket-tag ticket-tag-choice" style="--tag-color: {{ $tag['color'] }};">
                            <input type="checkbox" name="tags[]" value="{{ $tag['id'] }}" @checked(in_array((int) $tag['id'], $ticketTagIds, true))>
                            {{ $tag['name'] }}
                        </label>
                    @endforeach
                </div>
            </fieldset>
            @endif
            <div class="d-flex gap-1 flex-wrap">
                <button type="submit" class="btn btn-primary btn-sm">Enregistrer</button>
                @if ((int) $ticket['assigned_to'] !== (int) current_user_id())
                    <button type="submit" name="assign_me" value="1" class="btn btn-outline btn-sm">Me l'assigner</button>
                @endif
            </div>
        </form>
    </div>
</div>
</div>

<h2>Conversation</h2>

<div class="mb-3">
    @php
 foreach ($messages as $msg):
        $isStaff = in_array($msg['global_role'], ['moderator', 'admin', 'superadmin'], true);
        $roleLabel = match ($msg['global_role']) {
            'superadmin' => 'Super-admin',
            'admin'      => 'Admin',
            'moderator'  => 'Modérateur',
            default      => null,
        };
    
@endphp
        <div class="card mb-2" style="border-left: 4px solid {!! $isStaff ? 'var(--primary, #4361ee)' : 'var(--gray, #6c757d)' !!};">
            <div class="card-body">
                <div class="d-flex justify-between align-center mb-1">
                    <div class="d-flex align-center gap-1">
                        @if (!empty($msg['avatar']))
                            <img src="{{ $msg['avatar'] }}" alt="" style="width:28px;height:28px;border-radius:50%;object-fit:cover;">
                        @else
                            <span style="width:28px;height:28px;border-radius:50%;background:var(--primary,#4361ee);color:#fff;display:inline-flex;align-items:center;justify-content:center;font-size:0.8rem;font-weight:600;">{!! strtoupper(mb_substr($msg['username'], 0, 1)) !!}</span>
                        @endif
                        <strong>
                            {{ $msg['username'] }}
                            @if ($isStaff)
                                <span class="badge badge-info">{!! $roleLabel !!}</span>
                            @endif
                        </strong>
                    </div>
                    <small class="text-muted">{!! date('d/m/Y H:i', strtotime($msg['created_at'])) !!}</small>
                </div>
                <div style="white-space: pre-wrap;">{{ $msg['body'] }}</div>
            </div>
        </div>
    @endforeach
</div>

@if ($ticket['status'] !== 'closed')
    <div class="card">
        <div class="card-body">
            <form method="POST" action="/admin/contact/{!! $ticket['id'] !!}/reply">
                {!! csrf_field() !!}
                <div class="form-group">
                    <label for="body" class="form-label">Répondre</label>
                    <textarea name="body" id="body" class="form-control" rows="4" required></textarea>
                </div>
                <button type="submit" class="btn btn-primary">Envoyer</button>
            </form>
        </div>
    </div>
@else
    <div class="alert alert-info">Ce ticket est fermé.</div>
@endif
@endsection
