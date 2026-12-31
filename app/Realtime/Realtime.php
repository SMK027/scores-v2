<?php

declare(strict_types=1);

namespace App\Realtime;

use App\Events\LiveChannelChanged;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Point d'entrée des signaux temps réel. Sans Reverb configuré, ne fait rien : les pages continuent
 * de se mettre à jour par polling. Une indisponibilité du serveur WebSocket ne fait jamais échouer
 * l'action de l'utilisateur.
 *
 * Les signaux sont regroupés et envoyés en fin de requête (un par canal), une fois toutes les
 * écritures faites : le navigateur relit alors l'état final, pas un état intermédiaire.
 */
final class Realtime
{
    /** @var array<string, string> canal => motif */
    private static array $pending = [];

    /**
     * Branche l'envoi en fin de requête sur l'application courante (une par requête, et une
     * nouvelle à chaque test : sans remise à zéro, les signaux d'un test passaient au suivant).
     */
    public static function register(): void
    {
        self::$pending = [];
        app()->terminating(static fn () => self::flush());
    }

    /**
     * Envoie les signaux en attente (appelé en fin de requête ou de commande).
     */
    public static function flush(): void
    {
        $pending = self::$pending;
        self::$pending = [];
        foreach ($pending as $channel => $reason) {
            try {
                broadcast(new LiveChannelChanged($channel, $reason));
            } catch (Throwable $e) {
                Log::warning('Signal temps réel non diffusé', ['channel' => $channel, 'error' => $e->getMessage()]);
            }
        }
    }

    /**
     * Canaux en attente d'envoi (tests).
     *
     * @return array<string, string>
     */
    public static function pending(): array
    {
        return self::$pending;
    }

    public static function enabled(): bool
    {
        return (bool) config('scores.realtime.enabled');
    }

    public static function user(int $userId, string $reason = 'notification'): void
    {
        self::send('user.' . $userId, $reason);
    }

    public static function lobby(int $lobbyId, string $reason = 'changed'): void
    {
        self::send('lobby.' . $lobbyId, $reason);
    }

    public static function play(int $sessionId, string $reason = 'changed'): void
    {
        self::send('play.' . $sessionId, $reason);
    }

    /** Écran géant d'une compétition : canal public, nommé par le jeton secret du lien. */
    public static function screen(string $token, string $reason = 'changed'): void
    {
        self::send('screen.' . $token, $reason);
    }

    /**
     * Configuration transmise au navigateur (null si le temps réel est désactivé).
     *
     * @return array{key: string, host: string, port: int, scheme: string}|null
     */
    public static function clientConfig(): ?array
    {
        if (!self::enabled()) {
            return null;
        }

        return [
            'key'    => (string) config('scores.realtime.key'),
            'host'   => (string) config('scores.realtime.host'),
            'port'   => (int) config('scores.realtime.port'),
            'scheme' => (string) config('scores.realtime.scheme'),
        ];
    }

    /**
     * Origine WebSocket à autoriser dans la CSP (ex. wss://scores.example.com:443).
     */
    public static function socketOrigin(): ?string
    {
        $config = self::clientConfig();
        if ($config === null || $config['host'] === '') {
            return null;
        }
        $scheme = $config['scheme'] === 'https' ? 'wss' : 'ws';

        return "{$scheme}://{$config['host']}:{$config['port']}";
    }

    private static function send(string $channel, string $reason): void
    {
        if (self::enabled()) {
            self::$pending[$channel] = $reason;
        }
    }
}
