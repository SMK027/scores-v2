<?php

declare(strict_types=1);

namespace App\Models;


/**
 * Modèle LoginLock – verrous fail2ban qui bloquent UNIQUEMENT la connexion.
 * Contrairement à IpBan / UserBan, ces verrous n'affectent pas la navigation.
 */
class LoginLock extends Model
{
    protected $table = 'login_locks';

    /**
     * Cherche un verrou actif pour une IP.
     *
     * @return array|null  Ligne du verrou ou null
     */
    public function findActiveByIp(string $ip): ?array
    {
        return static::row($this->q()->where('ip_address', $ip)->where('locked_until', '>', now())->orderByDesc('locked_until'));
    }

    /**
     * Cherche un verrou actif pour un compte.
     *
     * @return array|null  Ligne du verrou ou null
     */
    public function findActiveByUser(int $userId): ?array
    {
        return static::row($this->q()->where('user_id', $userId)->where('locked_until', '>', now())->orderByDesc('locked_until'));
    }

    /**
     * Crée un verrou pour une IP.
     */
    public function lockIp(string $ip, string $lockedUntil, string $reason = ''): int
    {
        return $this->insertRow([
            'ip_address'   => $ip,
            'locked_until' => $lockedUntil,
            'reason'       => $reason,
        ]);
    }

    /**
     * Crée un verrou pour un compte.
     */
    public function lockUser(int $userId, string $lockedUntil, string $reason = ''): int
    {
        return $this->insertRow([
            'user_id'      => $userId,
            'locked_until' => $lockedUntil,
            'reason'       => $reason,
        ]);
    }

    /**
     * Supprime les verrous expirés (nettoyage).
     */
    public function cleanExpired(): int
    {
        return $this->q()->where('locked_until', '<=', now())->delete();
    }
}
