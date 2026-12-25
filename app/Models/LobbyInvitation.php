<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Invitation à rejoindre un salon de jeu.
 */
class LobbyInvitation extends Model
{
    protected $table = 'lobby_invitations';

    public function lobby(): BelongsTo
    {
        return $this->belongsTo(Lobby::class);
    }

    public function invitedUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'invited_user_id');
    }

    public function scopePending(Builder $query): void
    {
        $query->where($query->qualifyColumn('status'), 'pending');
    }
}
