<?php

declare(strict_types=1);

namespace App\Models;


/**
 * Configuration du leaderboard global (seuils d'eligibilite).
 */
class LeaderboardConfig extends Model
{
    protected $table = 'leaderboard_config';

    /**
     * Valeurs par defaut.
     */
    private static array $defaults = [
        'min_rounds_played' => '5',
        'min_spaces_played' => '2',
    ];

    /**
     * Retourne la configuration complete.
     * Cree la table et les lignes par defaut si necessaire.
     *
     * @return array<string, string>
     */
    public function getConfig(): array
    {
        try {
            $rows = static::rows($this->q()->select('setting_key', 'setting_value'));
        } catch (\PDOException $e) {
            return self::$defaults;
        }

        if (empty($rows)) {
            return self::$defaults;
        }

        $config = [];
        foreach ($rows as $row) {
            $config[$row['setting_key']] = $row['setting_value'];
        }

        return array_merge(self::$defaults, $config);
    }

    /**
     * Met a jour un parametre.
     */
    public function updateSetting(string $key, string $value): bool
    {
        $this->q()->updateOrInsert(['setting_key' => $key], ['setting_value' => $value]);

        return true;
    }

    /**
     * Met a jour toute la configuration d'un coup.
     *
     * @param array<string, string> $settings
     */
    public function updateAll(array $settings): void
    {
        foreach ($settings as $key => $value) {
            $this->updateSetting($key, $value);
        }
    }

    /**
     * Recuperation typage int.
     */
    public function getInt(string $key): int
    {
        $config = $this->getConfig();
        return (int) ($config[$key] ?? self::$defaults[$key] ?? 0);
    }
}
