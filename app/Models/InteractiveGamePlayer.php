<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Joueur inscrit à une partie interactive (morpion, yams).
 */
class InteractiveGamePlayer extends Model
{
    protected $table = 'interactive_game_players';

    public function session(): BelongsTo
    {
        return $this->belongsTo(InteractiveGameSession::class, 'session_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
