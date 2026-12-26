<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;

use Illuminate\Database\Eloquent\Relations\HasMany;

use Illuminate\Database\Eloquent\Relations\BelongsTo;


/**
 * Modèle ContactTicket - Tickets de contact entre espaces et modération.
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

    public const CATEGORIES = [
        'assistance'           => 'Demande d\'assistance',
        'competition_request'  => 'Demande de compétition',
        'restriction_contest'  => 'Contestation de restriction',
        'member_report'        => 'Signalement de membre(s)',
        'bug_report'           => 'Signalement de bug',
    ];

    public const STATUSES = [
        'open'        => 'Ouvert',
        'in_progress' => 'En cours',
        'closed'      => 'Fermé',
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
     * Liste tous les tickets (admin).
     */
    public function findAll(string $status = '', string $category = '', int $page = 1, int $perPage = 50): array
    {
        $filtered = $this->q('t')
            ->when($status !== '', fn (Builder $q) => $q->where('t.status', $status))
            ->when($category !== '', fn (Builder $q) => $q->where('t.category', $category));

        return static::paginateRows($this->q('t')
            ->join('users as u', 'u.id', '=', 't.user_id')
            ->join('spaces as s', 's.id', '=', 't.space_id')
            ->when($status !== '', fn (Builder $q) => $q->where('t.status', $status))
            ->when($category !== '', fn (Builder $q) => $q->where('t.category', $category))
            ->select('t.*', 'u.username as author_username', 's.name as space_name')
            ->selectSub($this->messageCountSubquery(), 'message_count')
            ->orderByRaw("FIELD(t.status, 'open', 'in_progress', 'closed')")
            ->orderByDesc('t.updated_at'), $page, $perPage, $filtered);
    }

    /**
     * Récupère un ticket avec ses détails.
     */
    public function findWithDetails(int $id): ?array
    {
        return static::row($this->q('t')
            ->join('users as u', 'u.id', '=', 't.user_id')
            ->join('spaces as s', 's.id', '=', 't.space_id')
            ->where('t.id', $id)
            ->select('t.*', 'u.username as author_username', 's.name as space_name'));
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
        return self::CATEGORIES[$category] ?? $category;
    }

    /**
     * Libellé du statut.
     */
    public static function statusLabel(string $status): string
    {
        return self::STATUSES[$status] ?? $status;
    }
}
