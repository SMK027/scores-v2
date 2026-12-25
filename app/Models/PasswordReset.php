<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;


/**
 * Modèle PasswordReset - Tokens de réinitialisation de mot de passe.
 */
class PasswordReset extends Model
{
    protected $table = 'password_resets';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Crée un token de réinitialisation pour un utilisateur.
     * Invalide les tokens précédents non utilisés.
     *
     * @param int $expiresInMinutes Durée de validité en minutes (défaut: 30, max: 4320 soit 3 jours)
     * @return string Le token généré
     */
    public function createToken(int $userId, int $expiresInMinutes = 30): string
    {
        // Plafonner à 3 jours (4320 minutes)
        $expiresInMinutes = min(max($expiresInMinutes, 1), 4320);

        // Invalider les anciens tokens
        $this->q()->where(['user_id' => $userId, 'used' => 0])->update(['used' => 1]);

        // Générer un nouveau token
        $token = bin2hex(random_bytes(32));
        $expiresAt = date('Y-m-d H:i:s', time() + $expiresInMinutes * 60);

        $this->insertRow([
            'user_id'    => $userId,
            'token'      => $token,
            'expires_at' => $expiresAt,
            'used'       => 0,
        ]);

        return $token;
    }

    /**
     * Trouve un token valide (non expiré et non utilisé).
     */
    public function findValidToken(string $token): ?array
    {
        return static::row($this->q('pr')
            ->join('users as u', 'u.id', '=', 'pr.user_id')
            ->where('pr.token', $token)
            ->where('pr.used', 0)
            ->where('pr.expires_at', '>', now())
            ->select('pr.*', 'u.email', 'u.username'));
    }

    /**
     * Marque un token comme utilisé.
     */
    public function markUsed(string $token): bool
    {
        $this->q()->where('token', $token)->update(['used' => 1]);

        return true;
    }

    /**
     * Supprime les tokens expirés (nettoyage).
     */
    public function purgeExpired(): int
    {
        return $this->q()->where('expires_at', '<', now())->orWhere('used', 1)->delete();
    }
}
