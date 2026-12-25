<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;


class ActivityLog extends Model
{
    protected $table = 'activity_logs';

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Journalise une action sur un espace.
     */
    public static function logSpace(
        int $spaceId,
        string $action,
        ?int $userId,
        ?string $entityType = null,
        ?int $entityId = null,
        ?array $details = null
    ): int {
        return (new self())->log('space', $spaceId, $action, $userId, $entityType, $entityId, null, $details);
    }

    /**
     * Journalise une action sur une compétition.
     */
    public static function logCompetition(
        int $competitionId,
        string $action,
        ?int $userId,
        ?string $entityType = null,
        ?int $entityId = null,
        ?int $sessionId = null,
        ?array $details = null
    ): int {
        return (new self())->log('competition', $competitionId, $action, $userId, $entityType, $entityId, $sessionId, $details);
    }

    /**
     * Journalise une action d'administration.
     */
    public static function logAdmin(
        string $action,
        ?int $userId,
        ?string $entityType = null,
        ?int $entityId = null,
        ?array $details = null
    ): int {
        return (new self())->log('admin', null, $action, $userId, $entityType, $entityId, null, $details);
    }

    /**
     * Journalise une action d'authentification.
     */
    public static function logAuth(
        string $action,
        ?int $userId,
        ?array $details = null
    ): int {
        return (new self())->log('auth', null, $action, $userId, null, null, null, $details);
    }

    /**
     * Méthode interne de journalisation.
     */
    private function log(
        string $scope,
        ?int $scopeId,
        string $action,
        ?int $userId,
        ?string $entityType,
        ?int $entityId,
        ?int $sessionId,
        ?array $details
    ): int {
        return $this->insertRow([
            'scope' => $scope,
            'scope_id' => $scopeId,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'user_id' => $userId,
            'session_id' => $sessionId,
            'ip_address' => get_client_ip(),
            'details' => $details ? json_encode($details, JSON_UNESCAPED_UNICODE) : null,
        ]);
    }

    /**
     * Récupère les logs d'un espace avec pagination.
     */
    public function getBySpace(int $spaceId, int $limit = 50, int $offset = 0): array
    {
        return static::rows($this->q('al')
            ->leftJoin('users as u', 'u.id', '=', 'al.user_id')
            ->where('al.scope', 'space')
            ->where('al.scope_id', $spaceId)
            ->orderByDesc('al.created_at')
            ->offset($offset)
            ->limit($limit)
            ->select('al.*', 'u.username'));
    }

    /**
     * Récupère les logs d'une compétition avec pagination.
     */
    public function getByCompetition(int $competitionId, int $limit = 50, int $offset = 0): array
    {
        return static::rows($this->q('al')
            ->leftJoin('users as u', 'u.id', '=', 'al.user_id')
            ->where('al.scope', 'competition')
            ->where('al.scope_id', $competitionId)
            ->orderByDesc('al.created_at')
            ->offset($offset)
            ->limit($limit)
            ->select('al.*', 'u.username'));
    }

    /**
     * Récupère les logs d'administration avec pagination.
     */
    public function getAdminLogs(int $limit = 50, int $offset = 0): array
    {
        return static::rows($this->q('al')
            ->leftJoin('users as u', 'u.id', '=', 'al.user_id')
            ->where('al.scope', 'admin')
            ->orderByDesc('al.created_at')
            ->offset($offset)
            ->limit($limit)
            ->select('al.*', 'u.username'));
    }

    /**
     * Récupère tous les logs avec filtres et pagination.
     */
    public function search(array $filters = [], int $page = 1, int $perPage = 50): array
    {
        $query = $this->q('al')
            ->leftJoin('users as u', 'u.id', '=', 'al.user_id')
            ->when(!empty($filters['scope']), fn (Builder $q) => $q->where('al.scope', $filters['scope']))
            ->when(!empty($filters['action']), fn (Builder $q) => $q->where('al.action', 'like', '%' . $filters['action'] . '%'))
            ->when(!empty($filters['user']), fn (Builder $q) => $q->where('u.username', 'like', '%' . $filters['user'] . '%'))
            ->select('al.*', 'u.username')
            ->orderByDesc('al.created_at');

        return static::paginateRows($query, $page, $perPage, null, 1);
    }
}
