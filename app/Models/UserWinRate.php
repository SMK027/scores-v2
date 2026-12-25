<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Taux de victoire global par compte (vue SQL v_user_win_rate, lecture seule).
 */
class UserWinRate extends Model
{
    protected $table = 'v_user_win_rate';

    protected $primaryKey = 'user_id';

    public $incrementing = false;

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
