<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Support\Facades\Cache;

/**
 * Modèle Announcement — bandeaux d'annonce du site (information, nouveauté, avertissement, maintenance).
 *
 * Les annonces actives sont peu nombreuses : elles sont mises en cache en bloc (vidé à chaque écriture)
 * puis filtrées en PHP selon la période de diffusion et le public visé.
 */
class Announcement extends Model
{
    protected $table = 'announcements';

    private const CACHE_KEY = 'announcements.active';

    public const TYPES = [
        'info'        => 'Information',
        'success'     => 'Nouveauté',
        'warning'     => 'Avertissement',
        'maintenance' => 'Maintenance',
    ];

    /** Classe CSS du bandeau (resources/css/components/site-banner.css). */
    public const TYPE_STYLES = [
        'info'        => 'info',
        'success'     => 'success',
        'warning'     => 'warning',
        'maintenance' => 'danger',
    ];

    public const TYPE_ICONS = [
        'info'        => 'ℹ️',
        'success'     => '✨',
        'warning'     => '⚠️',
        'maintenance' => '🛠️',
    ];

    public const AUDIENCES = [
        'all'           => 'Tout le monde',
        'authenticated' => 'Utilisateurs connectés',
        'guests'        => 'Visiteurs non connectés',
        'staff'         => 'Staff uniquement',
    ];

    /**
     * Annonces à afficher maintenant pour un visiteur (null : non connecté).
     *
     * @return list<array<string, mixed>>
     */
    public static function visibleFor(?User $user): array
    {
        $isStaff = in_array($user?->global_role, ['superadmin', 'admin', 'moderator'], true);
        $now = date('Y-m-d H:i:s');

        return array_values(array_filter(self::activeRows(), static function (array $a) use ($user, $isStaff, $now): bool {
            if ($a['starts_at'] !== null && $a['starts_at'] > $now) {
                return false;
            }
            if ($a['ends_at'] !== null && $a['ends_at'] <= $now) {
                return false;
            }

            return match ($a['audience']) {
                'authenticated' => $user !== null,
                'guests'        => $user === null,
                'staff'         => $isStaff,
                default         => true,
            };
        }));
    }

    /**
     * Annonces activées (toutes périodes), ordonnées par importance puis date.
     *
     * @return list<array<string, mixed>>
     */
    private static function activeRows(): array
    {
        return Cache::rememberForever(self::CACHE_KEY, static function (): array {
            try {
                return static::rows(static::query()
                    ->where('is_active', 1)
                    ->orderByRaw("FIELD(type, 'maintenance', 'warning', 'info', 'success')")
                    ->orderByDesc('id'));
            } catch (\Throwable) {
                return []; // Table absente (avant migration).
            }
        });
    }

    public static function flushCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }

    /**
     * Liste complète pour l'administration, avec l'auteur.
     *
     * @return list<array<string, mixed>>
     */
    public function findAllForAdmin(): array
    {
        return static::rows($this->q('a')
            ->leftJoin('users as u', 'u.id', '=', 'a.created_by')
            ->select('a.*', 'u.username as author_username')
            ->orderByDesc('a.is_active')
            ->orderByDesc('a.id'));
    }

    /**
     * État de diffusion d'une annonce : active, scheduled, expired ou disabled.
     *
     * @param array<string, mixed> $a
     */
    public static function status(array $a): string
    {
        $now = date('Y-m-d H:i:s');

        return match (true) {
            !$a['is_active']                                => 'disabled',
            $a['ends_at'] !== null && $a['ends_at'] <= $now => 'expired',
            $a['starts_at'] !== null && $a['starts_at'] > $now => 'scheduled',
            default                                         => 'active',
        };
    }

    /**
     * Clé de fermeture côté navigateur : une annonce modifiée réapparaît.
     *
     * @param array<string, mixed> $a
     */
    public static function dismissKey(array $a): string
    {
        return $a['id'] . '-' . strtotime((string) $a['updated_at']);
    }

    /**
     * Forme exposée à l'API mobile.
     *
     * @param array<string, mixed> $a
     * @return array<string, mixed>
     */
    public static function toApi(array $a): array
    {
        $tz = new \DateTimeZone((string) config('app.timezone'));
        $iso = static fn (?string $d): ?string => $d ? (new \DateTimeImmutable($d, $tz))->format(\DateTimeInterface::ATOM) : null;

        return [
            'id'          => (int) $a['id'],
            'title'       => $a['title'],
            'message'     => $a['message'],
            'type'        => $a['type'],
            'link_url'    => $a['link_url'],
            'link_label'  => $a['link_label'],
            'dismissible' => (bool) $a['dismissible'],
            'dismiss_key' => self::dismissKey($a),
            'starts_at'   => $iso($a['starts_at']),
            'ends_at'     => $iso($a['ends_at']),
        ];
    }
}
