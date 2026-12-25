<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;


/**
 * Modèle Comment - Commentaires sur les parties.
 */
class Comment extends Model
{
    protected $table = 'comments';

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Récupère les commentaires d'une partie.
     */
    public function findByGame(int $gameId): array
    {
        return static::rows($this->q('c')
            ->join('users as u', 'u.id', '=', 'c.user_id')
            ->where('c.game_id', $gameId)
            ->orderBy('c.created_at')
            ->select('c.*', 'u.username', 'u.avatar'));
    }
}
