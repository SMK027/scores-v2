<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasBanFilters;
use Illuminate\Database\Eloquent\Relations\BelongsTo;


/**
 * Modèle UserBan - Bannissement de comptes utilisateurs.
 */
class UserBan extends Model
{
    use HasBanFilters;

    protected $table = 'user_bans';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Recherche un bannissement actif pour un utilisateur.
     * Exclut les bans expirés.
     */
    public function findActiveBan(int $userId): ?array
    {
        return static::row(static::whereActiveBan($this->q('ub'), 'ub')
            ->leftJoin('users as u_mod', 'u_mod.id', '=', 'ub.banned_by')
            ->where('ub.user_id', $userId)
            ->orderByDesc('ub.created_at')
            ->select('ub.*', 'u_mod.username as banned_by_username'));
    }

    /**
     * Crée un bannissement de compte.
     */
    public function ban(int $userId, ?int $bannedBy, string $reason, ?string $expiresAt): int
    {
        return $this->insertRow([
            'user_id'    => $userId,
            'banned_by'  => $bannedBy,
            'reason'     => $reason,
            'expires_at' => $expiresAt,
            'is_active'  => 1,
        ]);
    }

    /**
     * Liste tous les bannissements (actifs et inactifs), avec pagination.
     */
    public function listAll(int $page = 1, int $perPage = 20, string $filter = 'all'): array
    {
        $filtered = static::filterBans($this->q('ub'), 'ub', $filter);

        $rows = (clone $filtered)
            ->join('users as u', 'u.id', '=', 'ub.user_id')
            ->leftJoin('users as u_mod', 'u_mod.id', '=', 'ub.banned_by')
            ->leftJoin('users as u_rev', 'u_rev.id', '=', 'ub.revoked_by')
            ->select(
                'ub.*',
                'u.username as user_username',
                'u.email as user_email',
                'u_mod.username as banned_by_username',
                'u_rev.username as revoked_by_username',
            )
            ->orderByDesc('ub.created_at');

        return static::paginateRows($rows, $page, $perPage, $filtered, 1);
    }
}
