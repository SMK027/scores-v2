<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;


/**
 * Modèle EmailVerification - Tokens de vérification d'adresse email.
 * Génère et valide des codes à 6 chiffres à usage unique (validité : 15 min).
 */
class EmailVerification extends Model
{
    protected $table = 'email_verification_tokens';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Génère un nouveau code de vérification pour un utilisateur.
     * Invalide tous les codes précédents non utilisés.
     *
     * @return string Le code à 6 chiffres généré
     */
    public function generateCode(int $userId, string $email): string
    {
        // Invalider les anciens codes non utilisés
        $this->q()->where(['user_id' => $userId, 'used' => 0])->update(['used' => 1]);

        // Code à 6 chiffres aléatoire (cryptographiquement sûr)
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        $expiresAt = date('Y-m-d H:i:s', time() + 15 * 60); // 15 minutes

        $this->insertRow([
            'user_id'    => $userId,
            'email'      => $email,
            'code'       => $code,
            'expires_at' => $expiresAt,
            'used'       => 0,
        ]);

        return $code;
    }

    /**
     * Recherche un code valide (non expiré, non utilisé) pour un utilisateur.
     */
    public function findValidCode(int $userId, string $code): ?array
    {
        return static::row($this->q()
            ->where(['user_id' => $userId, 'code' => $code, 'used' => 0])
            ->where('expires_at', '>', now()));
    }

    /**
     * Marque un token comme utilisé.
     */
    public function markUsed(int $id): void
    {
        $this->updateRow($id, ['used' => 1]);
    }

    /**
     * Compte le nombre de codes générés pour un utilisateur au cours des dernières N heures.
     * Inclut tous les codes (utilisés ou non) afin de mesurer le volume d'envois réels.
     */
    public function countRecentCodes(int $userId, int $hours = 24): int
    {
        return $this->q()->where('user_id', $userId)->where('created_at', '>=', now()->subHours($hours))->count();
    }

    /**
     * Supprime les tokens expirés ou déjà utilisés (nettoyage).
     */
    public function purgeExpired(): int
    {
        return $this->q()->where('expires_at', '<', now())->orWhere('used', 1)->delete();
    }
}
