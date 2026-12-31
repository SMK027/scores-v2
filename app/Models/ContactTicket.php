<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;

use Illuminate\Database\Eloquent\Relations\HasMany;

use Illuminate\Database\Eloquent\Relations\BelongsTo;


/**
 * Modèle ContactTicket - Tickets de contact entre espaces et modération.
 * Catégorie (slug de ticket_categories), priorité, responsable et étiquettes servent au tri par la modération.
 */
class ContactTicket extends Model
{
    protected $table = 'contact_tickets';

    public function messages(): HasMany
    {
        return $this->hasMany(ContactMessage::class, 'ticket_id');
    }

    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function space(): BelongsTo
    {
        return $this->belongsTo(Space::class);
    }

    private function messageCountSubquery(): Builder
    {
        return ContactMessage::query()->selectRaw('COUNT(*)')->whereColumn('contact_messages.ticket_id', 't.id');
    }

    public const STATUSES = [
        'open'        => 'Ouvert',
        'in_progress' => 'En cours',
        'closed'      => 'Fermé',
    ];

    /** Priorités de traitement (posées par la modération, valeur initiale selon la catégorie). */
    public const PRIORITIES = [
        'urgent' => 'Urgente',
        'high'   => 'Haute',
        'normal' => 'Normale',
        'low'    => 'Basse',
    ];

    public const PRIORITY_BADGES = [
        'urgent' => 'badge-danger',
        'high'   => 'badge-warning',
        'normal' => 'badge-info',
        'low'    => 'badge-secondary',
    ];

    /**
     * Liste les tickets d'un espace avec pagination et filtre de statut.
     */
    public function findBySpace(int $spaceId, int $page = 1, int $perPage = 20, string $status = ''): array
    {
        $filtered = $this->q('t')
            ->where('t.space_id', $spaceId)
            ->when($status !== '', fn (Builder $q) => $q->where('t.status', $status));

        $rows = (clone $filtered)
            ->join('users as u', 'u.id', '=', 't.user_id')
            ->select('t.*', 'u.username as author_username')
            ->selectSub($this->messageCountSubquery(), 'message_count')
            ->orderByDesc('t.updated_at');

        return static::paginateRows($rows, $page, $perPage, $filtered);
    }

    /**
     * Liste tous les tickets (admin), filtrés et triés : statut, puis priorité, puis activité récente.
     *
     * @param array{status?: string, category?: string, priority?: string, assignee?: string, tag?: string} $filters
     *        assignee : « me » (avec $currentUserId), « none » ou identifiant d'un membre du staff.
     */
    public function findForAdmin(array $filters = [], int $page = 1, int $perPage = 50, ?int $currentUserId = null): array
    {
        $status   = (string) ($filters['status'] ?? '');
        $category = (string) ($filters['category'] ?? '');
        $priority = (string) ($filters['priority'] ?? '');
        $assignee = (string) ($filters['assignee'] ?? '');
        $tag      = (int) ($filters['tag'] ?? 0);

        $filtered = $this->q('t')
            ->when($status !== '', fn (Builder $q) => $q->where('t.status', $status))
            ->when($category !== '', fn (Builder $q) => $q->where('t.category', $category))
            ->when($priority !== '', fn (Builder $q) => $q->where('t.priority', $priority))
            ->when($assignee === 'none', fn (Builder $q) => $q->whereNull('t.assigned_to'))
            ->when($assignee === 'me', fn (Builder $q) => $q->where('t.assigned_to', (int) $currentUserId))
            ->when(ctype_digit($assignee), fn (Builder $q) => $q->where('t.assigned_to', (int) $assignee))
            ->when($tag > 0, fn (Builder $q) => $q->whereExists(fn ($sub) => $sub->from('contact_ticket_tag')
                ->whereColumn('contact_ticket_tag.ticket_id', 't.id')
                ->where('contact_ticket_tag.tag_id', $tag)));

        $rows = (clone $filtered)
            ->join('users as u', 'u.id', '=', 't.user_id')
            ->join('spaces as s', 's.id', '=', 't.space_id')
            ->leftJoin('users as a', 'a.id', '=', 't.assigned_to')
            ->select('t.*', 'u.username as author_username', 's.name as space_name', 'a.username as assignee_username')
            ->selectSub($this->messageCountSubquery(), 'message_count')
            ->orderByRaw("FIELD(t.status, 'open', 'in_progress', 'closed')")
            ->orderByRaw("FIELD(t.priority, 'urgent', 'high', 'normal', 'low')")
            ->orderByDesc('t.updated_at');

        $result = static::paginateRows($rows, $page, $perPage, $filtered);

        $tags = TicketTag::forTickets(array_map(static fn (array $t): int => (int) $t['id'], $result['data']));
        foreach ($result['data'] as &$ticket) {
            $ticket['tags'] = $tags[(int) $ticket['id']] ?? [];
        }
        unset($ticket);

        return $result;
    }

    /**
     * Nombre de tickets non fermés par priorité, et ceux qui n'ont pas de responsable.
     *
     * @return array{by_priority: array<string, int>, unassigned: int}
     */
    public function openSummary(): array
    {
        $open = $this->q()->where('status', '!=', 'closed');

        return [
            'by_priority' => array_map('intval', (clone $open)->selectRaw('priority, COUNT(*) as total')->groupBy('priority')->pluck('total', 'priority')->all()),
            'unassigned'  => (clone $open)->whereNull('assigned_to')->count(),
        ];
    }

    /**
     * Récupère un ticket avec ses détails.
     */
    public function findWithDetails(int $id): ?array
    {
        return static::row($this->q('t')
            ->join('users as u', 'u.id', '=', 't.user_id')
            ->join('spaces as s', 's.id', '=', 't.space_id')
            ->leftJoin('users as a', 'a.id', '=', 't.assigned_to')
            ->where('t.id', $id)
            ->select('t.*', 'u.username as author_username', 's.name as space_name', 'a.username as assignee_username'));
    }

    /**
     * Met à jour le statut d'un ticket.
     */
    public function updateStatus(int $id, string $status, ?int $closedBy = null): bool
    {
        $data = ['status' => $status];
        if ($status === 'closed') {
            $data['closed_by'] = $closedBy;
            $data['closed_at'] = date('Y-m-d H:i:s');
        }
        return (bool) $this->updateRow($id, $data);
    }

    /**
     * Libellé de la catégorie.
     */
    public static function categoryLabel(string $category): string
    {
        return TicketCategory::label($category);
    }

    /**
     * Libellé de la priorité.
     */
    public static function priorityLabel(string $priority): string
    {
        return self::PRIORITIES[$priority] ?? $priority;
    }

    /**
     * Ticket pour l'API mobile des espaces : libellé et couleur de catégorie ajoutés,
     * champs internes de la modération retirés.
     *
     * @param array<string, mixed> $ticket
     * @return array<string, mixed>
     */
    public static function forSpace(array $ticket): array
    {
        unset($ticket['priority'], $ticket['assigned_to'], $ticket['assigned_at'], $ticket['assignee_username'], $ticket['tags']);
        $ticket['category_label'] = TicketCategory::label((string) $ticket['category']);
        $ticket['category_color'] = TicketCategory::color((string) $ticket['category']);

        return $ticket;
    }

    /**
     * Libellé du statut.
     */
    public static function statusLabel(string $status): string
    {
        return self::STATUSES[$status] ?? $status;
    }
}
