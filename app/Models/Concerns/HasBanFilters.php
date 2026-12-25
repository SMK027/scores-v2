<?php

declare(strict_types=1);

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * Filtres communs aux bannissements (IP et comptes) : actif, expiré, révoqué.
 */
trait HasBanFilters
{
    /**
     * Ban actif : non révoqué et sans échéance ou échéance future.
     */
    protected static function whereActiveBan(Builder $query, string $alias): Builder
    {
        return $query->where("{$alias}.is_active", 1)
            ->where(fn (Builder $q) => $q->whereNull("{$alias}.expires_at")->orWhere("{$alias}.expires_at", '>', now()));
    }

    /**
     * Applique le filtre de liste : all, active, expired ou revoked.
     */
    protected static function filterBans(Builder $query, string $alias, string $filter): Builder
    {
        return match ($filter) {
            'active'  => static::whereActiveBan($query, $alias),
            'expired' => $query->where("{$alias}.is_active", 1)
                ->whereNotNull("{$alias}.expires_at")
                ->where("{$alias}.expires_at", '<=', now()),
            'revoked' => $query->where("{$alias}.is_active", 0),
            default   => $query,
        };
    }

    /**
     * Désactive les bans arrivés à échéance.
     */
    public function cleanExpired(): int
    {
        return $this->q()
            ->where('is_active', 1)
            ->whereNotNull('expires_at')
            ->where('expires_at', '<=', now())
            ->update(['is_active' => 0]);
    }

    /**
     * Révoque un ban.
     */
    public function revoke(int $banId, int $revokedBy): bool
    {
        return $this->updateRow($banId, ['is_active' => 0, 'revoked_by' => $revokedBy, 'revoked_at' => now()]);
    }
}
