<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;

use Illuminate\Database\Eloquent\Relations\BelongsTo;


/**
 * Modèle CompetitionSession – Sessions de saisie d'une compétition.
 */
class CompetitionSession extends Model
{
    protected $table = 'competition_sessions';

    protected $hidden = ['password'];

    public function competition(): BelongsTo
    {
        return $this->belongsTo(Competition::class);
    }

    public function refereeUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'referee_user_id');
    }

    public function games(): HasMany
    {
        return $this->hasMany(Game::class, 'session_id');
    }

    public function loginAttempts(): HasMany
    {
        return $this->hasMany(SessionLoginAttempt::class, 'session_id');
    }

    private function clearFailedAttempts(int $sessionId): void
    {
        SessionLoginAttempt::query()->where('session_id', $sessionId)->delete();
    }

    /**
     * Génère un mot de passe aléatoire de 12 caractères (lettres + chiffres).
     */
    public static function generatePassword(): string
    {
        $chars = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghjkmnpqrstuvwxyz23456789';
        $password = '';
        for ($i = 0; $i < 12; $i++) {
            $password .= $chars[random_int(0, strlen($chars) - 1)];
        }
        return $password;
    }

    /**
     * Sessions d'une compétition, triées par numéro.
     */
    public function findByCompetition(int $competitionId): array
    {
        return static::rows($this->q('cs')
            ->leftJoin('users as u', 'u.id', '=', 'cs.referee_user_id')
            ->where('cs.competition_id', $competitionId)
            ->select('cs.*', 'u.username as referee_user_username')
            ->selectSub(Game::query()->selectRaw('COUNT(*)')->whereColumn('games.session_id', 'cs.id'), 'game_count')
            ->orderBy('cs.session_number'));
    }

    /**
     * Trouve une session par compétition et numéro (pour vérifier le verrouillage).
     */
    public function findByCompetitionAndNumber(int $competitionId, int $sessionNumber): ?array
    {
        return $this->findOneBy(['competition_id' => $competitionId, 'session_number' => $sessionNumber]);
    }

    /**
     * Authentifie une session par numéro + mot de passe pour une compétition.
     * Refuse l'accès si la session est verrouillée (is_locked).
     */
    public function authenticate(int $competitionId, int $sessionNumber, string $password): ?array
    {
        $result = static::row($this->q('cs')
            ->join('competitions as c', 'c.id', '=', 'cs.competition_id')
            ->where('cs.competition_id', $competitionId)
            ->where('cs.session_number', $sessionNumber)
            ->where('cs.is_active', 1)
            ->where('cs.is_locked', 0)
            ->select('cs.*', 'c.space_id', 'c.name as competition_name', 'c.status as competition_status', 'c.starts_at', 'c.ends_at'));
        if (! $result || ! password_verify($password, (string) $result['password'])) {
            return null;
        }
        unset($result['password']);
        return $result;
    }

    /**
     * Empreinte stockée en base : le mot de passe en clair n'est jamais conservé.
     */
    public static function hashPassword(string $password): string
    {
        return password_hash($password, PASSWORD_DEFAULT);
    }

    // ================================================================
    // Tentatives de connexion & verrouillage
    // ================================================================

    /**
     * Enregistre une tentative de connexion échouée.
     */
    public function recordFailedAttempt(int $sessionId, string $ip): void
    {
        SessionLoginAttempt::query()->insert(['session_id' => $sessionId, 'ip_address' => $ip]);
    }

    /**
     * Compte les tentatives échouées récentes pour une session.
     */
    public function countRecentFailedAttempts(int $sessionId, int $windowMinutes = 15): int
    {
        return SessionLoginAttempt::query()
            ->where('session_id', $sessionId)
            ->where('attempted_at', '>=', now()->subMinutes($windowMinutes))
            ->count();
    }

    /**
     * Verrouille une session (bloque l'accès après trop de tentatives).
     */
    public function lock(int $sessionId): bool
    {
        return $this->updateRow($sessionId, ['is_locked' => 1]);
    }

    /**
     * Déverrouille une session et efface les tentatives échouées.
     */
    public function unlock(int $sessionId): bool
    {
        $this->clearFailedAttempts($sessionId);
        return $this->updateRow($sessionId, ['is_locked' => 0]);
    }

    /**
     * Réinitialise le mot de passe d'une session, la déverrouille et la réactive.
     */
    public function resetPassword(int $sessionId): string
    {
        $newPassword = self::generatePassword();
        $this->updateRow($sessionId, [
            'password'  => self::hashPassword($newPassword),
            'is_locked' => 0,
            'is_active' => 1,
        ]);
        $this->clearFailedAttempts($sessionId);
        return $newPassword;
    }

    /**
     * Prochain numéro de session pour une compétition.
     */
    public function nextSessionNumber(int $competitionId): int
    {
        return (int) $this->q()->where('competition_id', $competitionId)->max('session_number') + 1;
    }

    /**
     * Crée N sessions pour une compétition.
     *
     * @param array $referees  Tableau de ['name' => ..., 'email' => ...]
     * @return array Les sessions créées (avec id, session_number, referee_email et le mot de passe en clair, à transmettre une seule fois)
     */
    public function createBatch(int $competitionId, array $referees): array
    {
        $created = [];
        $nextNum = $this->nextSessionNumber($competitionId);

        foreach ($referees as $referee) {
            $name  = is_array($referee) ? trim($referee['name'] ?? '') : trim($referee);
            $email = is_array($referee) ? trim($referee['email'] ?? '') : '';
            $userId = is_array($referee) ? (int) ($referee['user_id'] ?? 0) : 0;

            $password = self::generatePassword();
            $id = $this->insertRow([
                'competition_id' => $competitionId,
                'session_number' => $nextNum,
                'referee_name'   => $name,
                'referee_email'  => $email ?: null,
                'referee_user_id' => $userId > 0 ? $userId : null,
                'password'       => self::hashPassword($password),
                'is_active'      => 1,
            ]);
            $created[] = [
                'id'             => $id,
                'session_number' => $nextNum,
                'referee_name'   => $name,
                'referee_email'  => $email ?: null,
                'referee_user_id' => $userId > 0 ? $userId : null,
                'password'       => $password,
            ];
            $nextNum++;
        }

        return $created;
    }

    /**
     * Désactive une session (interruption à distance).
     */
    public function deactivate(int $sessionId): bool
    {
        return $this->updateRow($sessionId, ['is_active' => 0]);
    }

    /**
     * Réactive une session.
     */
    public function reactivate(int $sessionId): bool
    {
        return $this->updateRow($sessionId, ['is_active' => 1]);
    }

    /**
     * Met une session en pause temporaire (désactivation jusqu'à pause_until).
     */
    public function pauseTemporarily(int $sessionId, int $minutes): bool
    {
        $minutes = max(1, $minutes);
        $pauseUntil = date('Y-m-d H:i:s', time() + ($minutes * 60));

        return $this->updateRow($sessionId, [
            'is_active' => 0,
            'pause_until' => $pauseUntil,
        ]);
    }

    /**
     * Réactive une session uniquement si sa pause est expirée.
     */
    public function reactivateIfPauseExpired(int $sessionId): bool
    {
        $this->q()
            ->whereKey($sessionId)
            ->where('is_active', 0)
            ->whereNotNull('pause_until')
            ->where('pause_until', '<=', now())
            ->whereNull('closed_at')
            ->update(['is_active' => 1, 'pause_until' => null]);

        return true;
    }

    /**
     * Ferme définitivement une session arbitre.
     */
    public function closePermanently(int $sessionId): bool
    {
        return $this->updateRow($sessionId, [
            'is_active' => 0,
            'pause_until' => null,
            'closed_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Retourne une session active d'une compétition assignée à un compte arbitre.
     */
    public function findAssignedSession(int $competitionId, int $userId): ?array
    {
        return static::row($this->q('cs')
            ->join('competitions as c', 'c.id', '=', 'cs.competition_id')
            ->where('cs.competition_id', $competitionId)
            ->where('cs.referee_user_id', $userId)
            ->where('cs.is_active', 1)
            ->orderBy('cs.session_number')
            ->select('cs.*', 'c.space_id', 'c.name as competition_name', 'c.status as competition_status'));
    }

    /**
     * Sessions non clôturées assignées à un compte arbitre, avec compétition, espace et nombre de parties.
     */
    public function findOpenAssignedToUser(int $userId): array
    {
        return static::rows($this->q('cs')
            ->join('competitions as c', 'c.id', '=', 'cs.competition_id')
            ->join('spaces as s', 's.id', '=', 'c.space_id')
            ->where('cs.referee_user_id', $userId)
            ->whereNull('cs.closed_at')
            ->select(
                'cs.id', 'cs.competition_id', 'cs.session_number', 'cs.referee_name',
                'cs.is_active', 'cs.is_locked', 'cs.pause_until', 'cs.closed_at',
                'c.name as competition_name', 'c.status as competition_status', 'c.space_id', 's.name as space_name'
            )
            ->selectSub(Game::query()->selectRaw('COUNT(*)')->whereColumn('games.session_id', 'cs.id'), 'game_count')
            ->orderByDesc('c.starts_at')
            ->orderBy('cs.session_number'));
    }
}
