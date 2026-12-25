<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;

use Illuminate\Database\Eloquent\Relations\HasMany;

use Illuminate\Database\Eloquent\Relations\BelongsTo;


/**
 * Modèle Space - Gestion des espaces de jeu.
 */
class Space extends Model
{
    protected $table = 'spaces';

    public function members(): HasMany
    {
        return $this->hasMany(SpaceMember::class);
    }

    public function players(): HasMany
    {
        return $this->hasMany(Player::class);
    }

    public function games(): HasMany
    {
        return $this->hasMany(Game::class);
    }

    public function competitions(): HasMany
    {
        return $this->hasMany(Competition::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /**
     * Sous-requête COUNT(*) des lignes rattachées à l'espace « s » (colonne space_id).
     */
    private static function countFor(Builder $query): Builder
    {
        return $query->selectRaw('COUNT(*)')->whereColumn($query->qualifyColumn('space_id'), 's.id');
    }

    /**
     * Retourne les espaces dont l'utilisateur est membre.
     */
    public function findByUser(int $userId): array
    {
        return static::rows($this->q('s')
            ->join('space_members as sm', fn ($join) => $join->on('sm.space_id', '=', 's.id')->where('sm.user_id', '=', $userId))
            ->leftJoin('users as u', 'u.id', '=', 's.created_by')
            ->select('s.*', 'sm.role as user_role', 'u.username as creator_name')
            ->selectSub(static::countFor(SpaceMember::query()), 'member_count')
            ->orderByDesc('s.updated_at'));
    }

    /**
     * Retourne un espace avec les infos supplémentaires.
     */
    public function findWithDetails(int $id): ?array
    {
        return static::row($this->q('s')
            ->leftJoin('users as u', 'u.id', '=', 's.created_by')
            ->where('s.id', $id)
            ->select('s.*', 'u.username as creator_name')
            ->selectSub(static::countFor(SpaceMember::query()), 'member_count')
            ->selectSub(static::countFor(Game::query()), 'game_count')
            ->selectSub(static::countFor(Player::query()->whereNull('players.deleted_at')), 'player_count')
            ->selectSub(
                GameType::query()->selectRaw('COUNT(*)')
                    ->where(fn (Builder $q) => $q->whereColumn('game_types.space_id', 's.id')->orWhere('game_types.is_global', 1)),
                'game_type_count'
            ));
    }

    /**
     * Clés de restriction possibles.
     */
    public const RESTRICTION_KEYS = [
        'games'        => 'Création/modification/suppression de parties',
        'members'      => 'Ajout/modification des membres',
        'invites'      => 'Création de liens d\'invitation',
        'competitions' => 'Création de compétitions',
        'game_types'   => 'Création/modification/suppression de types de jeux',
        'imports'      => 'Import de configuration d\'espace',
        'contact'      => 'Envoi de tickets de contact',
    ];

    /**
     * Retourne les restrictions actives d'un espace (tableau associatif).
     */
    public function getRestrictions(int $id): array
    {
        $space = $this->findRow($id);
        if (!$space || empty($space['restrictions'])) {
            return [];
        }
        $data = json_decode($space['restrictions'], true);
        return is_array($data) ? $data : [];
    }

    /**
     * Vérifie si une fonctionnalité est restreinte pour un espace.
     */
    public function isRestricted(int $spaceId, string $key): bool
    {
        $restrictions = $this->getRestrictions($spaceId);
        return !empty($restrictions[$key]);
    }

    /**
     * Met à jour les restrictions d'un espace.
     */
    public function setRestrictions(int $id, array $restrictions, ?string $reason, int $adminId): bool
    {
        $active = array_filter($restrictions);
        $json = empty($active) ? null : json_encode($active, JSON_UNESCAPED_UNICODE);

        return $this->q()->whereKey($id)->update([
            'restrictions'       => $json,
            'restriction_reason' => empty($active) ? null : $reason,
            'restricted_by'      => empty($active) ? null : $adminId,
            'restricted_at'      => empty($active) ? null : date('Y-m-d H:i:s'),
        ]) > 0;
    }

    /**
     * Vérifie si un espace a au moins une restriction active.
     */
    public function hasAnyRestriction(int $id): bool
    {
        return !empty($this->getRestrictions($id));
    }

    // ─── Auto-destruction programmée ──────────────────────────

    /**
     * Programme la suppression automatique d'un espace (datetime en Europe/Paris).
     */
    public function scheduleDeletion(int $id, string $datetimeParis, string $reason, int $adminId): bool
    {
        return $this->q()->whereKey($id)->update([
            'scheduled_deletion_at' => $datetimeParis,
            'deletion_reason'       => $reason,
            'deletion_scheduled_by' => $adminId,
        ]) > 0;
    }

    /**
     * Annule la suppression programmée d'un espace.
     */
    public function cancelDeletion(int $id): bool
    {
        return $this->q()->whereKey($id)->update([
            'scheduled_deletion_at' => null,
            'deletion_reason'       => null,
            'deletion_scheduled_by' => null,
        ]) > 0;
    }

    /**
     * Vérifie si un espace est programmé pour suppression.
     */
    public function isScheduledForDeletion(int $id): bool
    {
        $space = $this->findRow($id);
        return $space && !empty($space['scheduled_deletion_at']);
    }

    /**
     * Retourne tous les espaces dont la date de suppression est dépassée.
     */
    public function findDueForDeletion(): array
    {
        $now = (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Paris')))->format('Y-m-d H:i:s');
        return static::rows($this->q()->whereNotNull('scheduled_deletion_at')->where('scheduled_deletion_at', '<=', $now));
    }
}
