<?php

declare(strict_types=1);

namespace App\Models;


/**
 * Modèle LoginAttempt – enregistre les tentatives de connexion échouées.
 */
class LoginAttempt extends Model
{
    protected $table = 'login_attempts';

    /**
     * Enregistre une tentative échouée.
     */
    public function record(string $ip, ?string $email = null, ?int $userId = null): int
    {
        return $this->insertRow([
            'ip_address' => $ip,
            'email'      => $email,
            'user_id'    => $userId,
        ]);
    }

    /**
     * Compte les tentatives récentes pour une IP dans la fenêtre donnée.
     */
    public function countRecentByIp(string $ip, int $windowMinutes): int
    {
        return $this->q()->where('ip_address', $ip)->where('attempted_at', '>=', now()->subMinutes($windowMinutes))->count();
    }

    /**
     * Compte les tentatives récentes pour un compte dans la fenêtre donnée.
     */
    public function countRecentByUser(int $userId, int $windowMinutes): int
    {
        return $this->q()->where('user_id', $userId)->where('attempted_at', '>=', now()->subMinutes($windowMinutes))->count();
    }

    /**
     * Supprime les tentatives plus anciennes que X minutes (nettoyage).
     */
    public function cleanOld(int $olderThanMinutes = 1440): int
    {
        return $this->q()->where('attempted_at', '<', now()->subMinutes($olderThanMinutes))->delete();
    }

    /**
     * Efface les tentatives pour une IP (après ban appliqué).
     */
    public function clearByIp(string $ip): bool
    {
        $this->q()->where('ip_address', $ip)->delete();

        return true;
    }

    /**
     * Efface les tentatives pour un utilisateur (après ban appliqué).
     */
    public function clearByUser(int $userId): bool
    {
        $this->q()->where('user_id', $userId)->delete();

        return true;
    }
}
