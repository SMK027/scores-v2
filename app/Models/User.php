<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

use Illuminate\Support\Facades\DB;
use Illuminate\Auth\Authenticatable;
use Illuminate\Contracts\Auth\Authenticatable as AuthenticatableContract;


/**
 * Modèle User - Gestion des utilisateurs.
 *
 * @property int         $id
 * @property string      $username
 * @property string      $email
 * @property string      $password_hash
 * @property string      $global_role
 * @property string|null $account_status
 * @property bool|int    $is_anonymized
 * @property string|null $restrictions
 * @property-read string $name Nom affiché aux superviseurs (voir getNameAttribute)
 */
class User extends Model implements AuthenticatableContract
{
    use Authenticatable;

    protected $table = 'users';

    protected $hidden = ['password_hash'];

    /**
     * Auteur transmis à la plateforme de supervision (le package lit auth()->user()->name).
     * Pendant une prise de contrôle, le membre du staff réel apparaît avec le compte utilisé.
     */
    public function getNameAttribute(): string
    {
        $username = (string) ($this->attributes['username'] ?? '');
        $request = request();
        $impersonator = $request->hasSession() ? $request->session()->get('impersonator_username') : null;

        if ($impersonator && (int) auth()->id() === (int) $this->getKey()) {
            return $impersonator . ' (en tant que ' . $username . ')';
        }

        return $username;
    }

    /** Pas de colonne remember_token : « se souvenir de moi » via la table remember_tokens. */
    public function memberships(): HasMany
    {
        return $this->hasMany(SpaceMember::class);
    }

    public function players(): HasMany
    {
        return $this->hasMany(Player::class);
    }

    public function notifications(): HasMany
    {
        return $this->hasMany(Notification::class);
    }

    public function winRate(): HasOne
    {
        return $this->hasOne(UserWinRate::class);
    }

    public function getRememberTokenName(): string
    {
        return '';
    }

    public function getAuthPasswordName(): string
    {
        return 'password_hash';
    }

    public function isGlobalStaff(): bool
    {
        return in_array($this->global_role, ['superadmin', 'admin', 'moderator'], true);
    }


    /**
     * Normalise un email pour les contrôles d'unicité.
     * - Lowercase global
     * - Gmail/Googlemail: suppression des points et du +alias sur la partie locale
     */
    public static function normalizeEmail(string $email): string
    {
        $email = trim(strtolower($email));

        if (!str_contains($email, '@')) {
            return $email;
        }

        [$local, $domain] = explode('@', $email, 2);

        if (in_array($domain, ['gmail.com', 'googlemail.com'], true)) {
            $local = explode('+', $local, 2)[0];
            $local = str_replace('.', '', $local);
            $domain = 'gmail.com';
        }

        return $local . '@' . $domain;
    }

    /**
     * Clés de restriction possibles au niveau compte utilisateur.
     */
    public const RESTRICTION_KEYS = [
        'space_create'               => 'Création d\'espaces',
        'space_join'                 => 'Ajout dans des espaces existants',
        'games_manage'               => 'Création/modification/suppression de parties',
        'games_participation'        => 'Participation aux parties',
        'competitions_participation' => 'Participation aux compétitions',
        'arbitration_access'         => 'Accès à l\'arbitrage',
        'profile_photo_manage'       => 'Création/modification/suppression de photo de profil',
        'comments_manage'            => 'Création/modification/suppression de commentaires',
    ];

    public const ACCOUNT_STATUS_ACTIVE = 'active';
    public const ACCOUNT_STATUS_PENDING_DELETION = 'pending_deletion';
    public const ACCOUNT_STATUS_SUSPENDED = 'suspended';

    /**
     * Crée un nouvel utilisateur avec mot de passe hashé.
     * La vérification email est requise pour les nouveaux comptes.
     */
    public function register(string $username, string $email, string $password): int
    {
        $email = trim($email);

        $payload = [
            'username'                    => $username,
            'email'                       => $email,
            'password_hash'               => password_hash($password, PASSWORD_DEFAULT),
            'global_role'                 => 'user',
            'email_verification_required' => 1,
            'email_normalized'            => self::normalizeEmail($email),
        ];

        return $this->insertRow($payload);
    }

    /**
     * Marque l'adresse email d'un utilisateur comme vérifiée.
     */
    public function markEmailVerified(int $id): bool
    {
        return $this->updateRow($id, ['email_verified_at' => date('Y-m-d H:i:s')]);
    }

    /**
     * Authentifie un utilisateur par email et mot de passe.
     */
    public function authenticate(string $email, string $password): ?array
    {
        $user = $this->findByEmail($email);
        if (!$user) {
            return null;
        }

        if (!password_verify($password, $user['password_hash'])) {
            return null;
        }

        // Ne pas retourner le hash du mot de passe
        unset($user['password_hash']);
        return $user;
    }

    /**
     * Trouve un utilisateur par nom d'utilisateur.
     */
    public function findByUsername(string $username): ?array
    {
        return $this->findOneBy(['username' => $username]);
    }

    /**
     * Trouve un utilisateur par email.
     */
    public function findByEmail(string $email): ?array
    {
        $email = trim($email);
        $normalized = self::normalizeEmail($email);

        return static::row($this->q()
            ->where(fn (Builder $q) => $q->where('email_normalized', $normalized)
                ->orWhere(fn (Builder $q) => $q->whereNull('email_normalized')->where('email', $email)))
            ->orderBy('id'));
    }

    /**
     * Met à jour le profil d'un utilisateur.
     */
    public function updateProfile(int $id, array $data): bool
    {
        $allowed = ['username', 'email', 'bio', 'avatar', 'show_win_rate_public'];
        $filtered = array_intersect_key($data, array_flip($allowed));
        if (empty($filtered)) {
            return false;
        }

        if (isset($filtered['email'])) {
            $filtered['email'] = trim((string) $filtered['email']);
            $filtered['email_normalized'] = self::normalizeEmail($filtered['email']);
        }

        return $this->updateRow($id, $filtered);
    }

    /**
     * Retourne les statistiques globales d'un utilisateur (tous espaces confondus).
     * Le taux de victoire est calculé sur les manches : manches gagnées / manches jouées.
     */
    public function getGlobalStats(int $userId): array
    {
        // Nombre d'espaces dont l'utilisateur est membre actuel avec un profil joueur
        $totalSpaces = Player::query()
            ->from('players as p')
            ->join('space_members as sm', fn ($join) => $join->on('sm.space_id', '=', 'p.space_id')->where('sm.user_id', '=', $userId))
            ->where('p.user_id', $userId)
            ->distinct()
            ->count('p.space_id');

        // Même règle que la vue v_user_win_rate, mais limitée aux manches de cet utilisateur :
        // la vue agrège toutes les manches de tous les utilisateurs avant de filtrer
        // (plusieurs secondes dès quelques millions de scores).
        $row = DB::selectOne(<<<'SQL'
            WITH my_scores AS (
                SELECT rs.round_id, rs.score
                FROM players p
                JOIN space_members sm ON sm.space_id = p.space_id AND sm.user_id = p.user_id
                JOIN round_scores rs ON rs.player_id = p.id
                JOIN rounds r ON r.id = rs.round_id AND r.status = 'completed'
                WHERE p.user_id = ? AND p.deleted_at IS NULL
            ),
            winning AS (
                SELECT mr.round_id,
                       CASE WHEN gt.win_condition IN ('lowest_score', 'ranking') THEN MIN(rs.score) ELSE MAX(rs.score) END AS winning_score
                FROM (SELECT DISTINCT round_id FROM my_scores) mr
                JOIN round_scores rs ON rs.round_id = mr.round_id
                JOIN rounds r ON r.id = mr.round_id
                JOIN games g ON g.id = r.game_id
                JOIN game_types gt ON gt.id = g.game_type_id
                GROUP BY mr.round_id, gt.win_condition
            )
            SELECT COUNT(*) AS total_rounds, COALESCE(SUM(ms.score = w.winning_score), 0) AS rounds_won
            FROM my_scores ms
            JOIN winning w ON w.round_id = ms.round_id
            SQL, [$userId]);

        $total = (int) ($row->total_rounds ?? 0);
        if ($total === 0) {
            return ['total_rounds' => 0, 'rounds_won' => 0, 'win_rate' => 0.0, 'total_spaces' => $totalSpaces];
        }
        $won = (int) $row->rounds_won;

        return [
            'total_rounds' => $total,
            'rounds_won'   => $won,
            'win_rate'     => round($won * 100 / $total, 2),
            'total_spaces' => $totalSpaces,
        ];
    }

    /**
     * Met à jour le mot de passe d'un utilisateur.
     */
    public function updatePassword(int $id, string $password): bool
    {
        return $this->updateRow($id, [
            'password_hash' => password_hash($password, PASSWORD_DEFAULT),
        ]);
    }

    /**
     * Met à jour le rôle global d'un utilisateur.
     */
    public function updateGlobalRole(int $id, string $role): bool
    {
        $validRoles = ['superadmin', 'admin', 'moderator', 'user'];
        if (!in_array($role, $validRoles, true)) {
            return false;
        }
        return $this->updateRow($id, ['global_role' => $role]);
    }

    /**
     * Retourne les restrictions actives d'un utilisateur.
     */
    public function getRestrictions(int $id): array
    {
        $user = $this->findRow($id);
        if (!$user || empty($user['restrictions'])) {
            return [];
        }
        $data = json_decode((string) $user['restrictions'], true);
        return is_array($data) ? $data : [];
    }

    /**
     * Vérifie si une fonctionnalité est restreinte pour un utilisateur.
     */
    public function isRestricted(int $userId, string $key): bool
    {
        $restrictions = $this->getRestrictions($userId);
        return !empty($restrictions[$key]);
    }

    /**
     * Met à jour les restrictions d'un utilisateur.
     */
    public function setRestrictions(int $id, array $restrictions, ?string $reason, int $adminId): bool
    {
        $active = array_filter($restrictions);
        $json = empty($active) ? null : json_encode($active, JSON_UNESCAPED_UNICODE);

        return $this->updateRow($id, [
            'restrictions' => $json,
            'restriction_reason' => empty($active) ? null : $reason,
            'restricted_by' => empty($active) ? null : $adminId,
            'restricted_at' => empty($active) ? null : date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Retourne les utilisateurs restreints pour une fonctionnalité donnée.
     */
    public function getUsersRestrictedBy(string $key): array
    {
        $rows = static::rows($this->q()
            ->whereNotNull('restrictions')
            ->orderBy('username')
            ->select('id', 'username', 'email', 'restriction_reason', 'restrictions'));
        $result = [];
        foreach ($rows as $row) {
            $restrictions = json_decode((string) ($row['restrictions'] ?? ''), true);
            if (!is_array($restrictions) || empty($restrictions[$key])) {
                continue;
            }
            $result[] = [
                'id' => (int) $row['id'],
                'username' => (string) ($row['username'] ?? ''),
                'email' => (string) ($row['email'] ?? ''),
                'restriction_reason' => (string) ($row['restriction_reason'] ?? ''),
            ];
        }

        return $result;
    }

    /**
     * Recherche d'utilisateurs par nom ou email (pour autocomplétion).
     * Exclut les rôles protégés sauf si $includStaff vaut true.
     */
    public function searchForBan(string $term, bool $includeStaff = false, int $limit = 15): array
    {
        $term = '%' . addcslashes($term, '\\%_') . '%';

        return static::rows($this->q()
            ->where(fn (Builder $q) => $q->where('username', 'like', $term)->orWhere('email', 'like', $term))
            // Sans le personnel : seuls les comptes « user ». Avec : tout sauf les superadmins
            // (même un superadmin ne peut pas se bannir lui-même via la recherche).
            ->when(
                !$includeStaff,
                fn (Builder $q) => $q->where('global_role', 'user'),
                fn (Builder $q) => $q->where('global_role', '!=', 'superadmin')
            )
            ->orderBy('username')
            ->limit($limit)
            ->select('id', 'username', 'email', 'global_role'));
    }

    /**
     * Liste tous les utilisateurs avec pagination et filtres.
     */
    public function paginate(int $page = 1, int $perPage = 20, array $filters = []): array
    {
        $username = trim((string) ($filters['username'] ?? ''));
        $email = trim((string) ($filters['email'] ?? ''));
        $role = trim((string) ($filters['global_role'] ?? ''));
        $createdDate = trim((string) ($filters['created_date'] ?? ''));

        $query = $this->q()
            ->when($username !== '', fn (Builder $q) => $q->where('username', 'like', '%' . $username . '%'))
            ->when($email !== '', fn (Builder $q) => $q->where('email', 'like', '%' . $email . '%'))
            ->when(
                $role !== '' && in_array($role, ['user', 'moderator', 'admin', 'superadmin'], true),
                fn (Builder $q) => $q->where('global_role', $role)
            )
            ->when(
                $createdDate !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $createdDate) === 1,
                fn (Builder $q) => $q->whereDate('created_at', $createdDate)
            )
            ->select(
                'id', 'username', 'email', 'avatar', 'global_role', 'restrictions', 'restricted_at',
                'email_verification_required', 'email_verified_at', 'is_anonymized', 'created_at'
            )
            ->orderByDesc('created_at');

        return static::paginateRows($query, $page, $perPage) + [
            'filters' => [
                'username' => $username,
                'email' => $email,
                'global_role' => $role,
                'created_date' => $createdDate,
            ],
        ];
    }

    /**
     * Place le compte en suppression demandée (grâce de 15 jours).
     *
     * @return string|null Date de suppression effective (Y-m-d H:i:s) si succès.
     */
    public function requestDeletion(int $id): ?string
    {
        $graceDays = (int) config('scores.account_deletion_grace_days', 15);
        $updated = $this->q()
            ->whereKey($id)
            ->where('account_status', self::ACCOUNT_STATUS_ACTIVE)
            ->update([
                'account_status'         => self::ACCOUNT_STATUS_PENDING_DELETION,
                'deletion_requested_at'  => DB::raw('NOW()'),
                'deletion_effective_at'  => DB::raw('DATE_ADD(NOW(), INTERVAL ' . $graceDays . ' DAY)'),
                'deletion_contact_email' => DB::raw('email'),
            ]);

        if ($updated <= 0) {
            return null;
        }

        $row = $this->findRow($id);
        return $row['deletion_effective_at'] ?? null;
    }

    /**
     * Annule une demande de suppression tant que l'échéance n'est pas atteinte.
     */
    public function cancelDeletionRequest(int $id): bool
    {
        return $this->q()
            ->whereKey($id)
            ->where('account_status', self::ACCOUNT_STATUS_PENDING_DELETION)
            ->whereNotNull('deletion_effective_at')
            ->where('deletion_effective_at', '>', now())
            ->update([
                'account_status'         => self::ACCOUNT_STATUS_ACTIVE,
                'deletion_requested_at'  => null,
                'deletion_effective_at'  => null,
                'deletion_contact_email' => null,
            ]) > 0;
    }

    /**
     * Retourne les demandes de suppression arrivées à échéance.
     */
    public function findDueDeletionRequests(int $limit = 100): array
    {
        return static::rows($this->q()
            ->where('account_status', self::ACCOUNT_STATUS_PENDING_DELETION)
            ->whereNotNull('deletion_effective_at')
            ->where('deletion_effective_at', '<=', now())
            ->orderBy('deletion_effective_at')
            ->limit(max(1, $limit)));
    }

    /**
     * Finalise la suppression: suspension définitive + anonymisation + déliaison des joueurs.
     */
    public function finalizeDeletion(int $id): bool
    {
        try {
            DB::beginTransaction();

            $user = static::row($this->q()->whereKey($id)->lockForUpdate());

            if (!$user || ($user['account_status'] ?? '') !== self::ACCOUNT_STATUS_PENDING_DELETION) {
                DB::rollBack();
                return false;
            }

            $passwordHash = password_hash(bin2hex(random_bytes(32)), PASSWORD_DEFAULT);
            $anonymizedUsername = 'deleted_user_' . $id;
            $anonymizedEmail = 'deleted+' . $id . '@anonymized.scores.local';

            $payload = [
                'username' => $anonymizedUsername,
                'email' => $anonymizedEmail,
                'password_hash' => $passwordHash,
                'avatar' => null,
                'bio' => null,
                'global_role' => 'user',
                'account_status' => self::ACCOUNT_STATUS_SUSPENDED,
                'is_anonymized' => 1,
                'anonymized_at' => date('Y-m-d H:i:s'),
                'show_win_rate_public' => 0,
                'restrictions' => null,
                'restriction_reason' => null,
                'restricted_by' => null,
                'restricted_at' => null,
                'email_normalized' => self::normalizeEmail($anonymizedEmail),
            ];

            $this->updateRow($id, $payload);

            // Le compte n'apparaît plus dans les membres d'espaces.
            SpaceMember::query()->where('user_id', $id)->delete();

            // Les joueurs liés au compte sont conservés mais dissociés.
            Player::query()->where('user_id', $id)->update(['user_id' => null]);

            // Révoquer les sessions persistantes.
            RememberToken::query()->where('user_id', $id)->delete();

            DB::commit();
            return true;
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }
    }
}
