<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Tentative de connexion échouée sur une session d'arbitrage.
 */
class SessionLoginAttempt extends Model
{
    protected $table = 'session_login_attempts';

    public function session(): BelongsTo
    {
        return $this->belongsTo(CompetitionSession::class, 'session_id');
    }
}
