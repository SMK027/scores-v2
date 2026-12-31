<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Réglages globaux du site stockés dans la table site_settings (clé/valeur).
 *
 * Lus à chaque requête par les middlewares (maintenance, fonctionnalités) : la table entière
 * est mise en cache et mémorisée pour la requête en cours (singleton), puis invalidée à l'écriture.
 */
class SiteSettings
{
    private const CACHE_KEY = 'site_settings.all';

    /** @var array<string, string|null>|null */
    private ?array $values = null;

    public static function instance(): self
    {
        return app(self::class);
    }

    /**
     * @return array<string, string|null>
     */
    public function all(): array
    {
        if ($this->values === null) {
            $this->values = Cache::rememberForever(self::CACHE_KEY, static function (): array {
                try {
                    return DB::table('site_settings')->pluck('setting_value', 'setting_key')->all();
                } catch (\Throwable) {
                    // Table absente (avant migration) : valeurs par défaut.
                    return [];
                }
            });
        }

        return $this->values;
    }

    public function get(string $key, ?string $default = null): ?string
    {
        $value = $this->all()[$key] ?? null;

        return $value ?? $default;
    }

    public function bool(string $key, bool $default = false): bool
    {
        $value = $this->get($key);

        return $value === null ? $default : $value === '1';
    }

    /**
     * Enregistre plusieurs réglages d'un coup (null efface la valeur).
     *
     * @param array<string, string|null> $values
     */
    public function setMany(array $values, ?int $userId = null): void
    {
        foreach ($values as $key => $value) {
            DB::table('site_settings')->updateOrInsert(
                ['setting_key' => $key],
                ['setting_value' => $value, 'updated_by' => $userId, 'updated_at' => now()],
            );
        }
        $this->flush();
    }

    public function set(string $key, ?string $value, ?int $userId = null): void
    {
        $this->setMany([$key => $value], $userId);
    }

    public function flush(): void
    {
        Cache::forget(self::CACHE_KEY);
        $this->values = null;
    }
}
