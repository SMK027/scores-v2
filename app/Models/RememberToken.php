<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;


/**
 * Modèle RememberToken - Jetons persistants "Se souvenir de moi".
 */
class RememberToken extends Model
{
    protected $table = 'remember_tokens';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Crée un token persistant.
     */
    public function createToken(
        int $userId,
        string $selector,
        string $tokenHash,
        string $expiresAt,
        ?string $createdIp,
        ?string $userAgent
    ): int {
        return $this->insertRow([
            'user_id'     => $userId,
            'selector'    => $selector,
            'token_hash'  => $tokenHash,
            'expires_at'  => $expiresAt,
            'created_ip'  => $createdIp,
            'user_agent'  => $userAgent,
            'last_used_at' => null,
        ]);
    }

    /**
     * Trouve un token par selector.
     */
    public function findBySelector(string $selector): ?array
    {
        return $this->findOneBy(['selector' => $selector]);
    }

    /**
     * Supprime un token par selector.
     */
    public function deleteBySelector(string $selector): bool
    {
        return $this->q()->where('selector', $selector)->delete() > 0;
    }

    /**
     * Supprime tous les tokens d'un utilisateur.
     */
    public function deleteByUser(int $userId): int
    {
        return $this->q()->where('user_id', $userId)->delete();
    }

    /**
     * Purge les tokens expirés.
     */
    public function purgeExpired(): int
    {
        return $this->q()->where('expires_at', '<', now())->delete();
    }

    /**
     * Met à jour la date de dernière utilisation.
     */
    public function touchToken(int $id): bool
    {
        return $this->updateRow($id, ['last_used_at' => date('Y-m-d H:i:s')]);
    }
}
