<?php

declare(strict_types=1);

namespace App\Models;

use App\Models\Concerns\HasBanFilters;



/**
 * Modèle IpBan - Bannissement d'adresses IP.
 */
class IpBan extends Model
{
    use HasBanFilters;

    protected $table = 'ip_bans';

    /**
     * Recherche un bannissement actif pour une adresse IP.
     */
    public function findActiveBan(string $ip): ?array
    {
        return static::row(static::whereActiveBan($this->q('ib'), 'ib')
            ->leftJoin('users as u_mod', 'u_mod.id', '=', 'ib.banned_by')
            ->where('ib.ip_address', $ip)
            ->orderByDesc('ib.created_at')
            ->select('ib.*', 'u_mod.username as banned_by_username'));
    }

    /**
     * Crée un bannissement d'IP.
     */
    public function ban(string $ip, ?int $bannedBy, string $reason, ?string $expiresAt): int
    {
        return $this->insertRow([
            'ip_address' => $ip,
            'banned_by'  => $bannedBy,
            'reason'     => $reason,
            'expires_at' => $expiresAt,
            'is_active'  => 1,
        ]);
    }

    /**
     * Liste tous les bannissements d'IP avec pagination.
     */
    public function listAll(int $page = 1, int $perPage = 20, string $filter = 'all'): array
    {
        $filtered = static::filterBans($this->q('ib'), 'ib', $filter);

        $rows = (clone $filtered)
            ->leftJoin('users as u_mod', 'u_mod.id', '=', 'ib.banned_by')
            ->leftJoin('users as u_rev', 'u_rev.id', '=', 'ib.revoked_by')
            ->select('ib.*', 'u_mod.username as banned_by_username', 'u_rev.username as revoked_by_username')
            ->orderByDesc('ib.created_at');

        return static::paginateRows($rows, $page, $perPage, $filtered, 1);
    }
}
