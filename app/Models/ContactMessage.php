<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;


/**
 * Modèle ContactMessage - Messages d'un ticket de contact.
 */
class ContactMessage extends Model
{
    protected $table = 'contact_messages';

    public function ticket(): BelongsTo
    {
        return $this->belongsTo(ContactTicket::class, 'ticket_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Liste les messages d'un ticket (conversation ordonnée).
     */
    public function findByTicket(int $ticketId): array
    {
        return static::rows($this->q('m')
            ->join('users as u', 'u.id', '=', 'm.user_id')
            ->where('m.ticket_id', $ticketId)
            ->orderBy('m.created_at')
            ->select('m.*', 'u.username', 'u.global_role', 'u.avatar'));
    }
}
