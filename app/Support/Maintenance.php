<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Mode maintenance applicatif (réglages site_settings, page /admin/maintenance ou commande scores:maintenance).
 *
 * Activé, il ferme le site et l'API au public (503) à partir de starts_at (immédiatement si vide) ;
 * le staff global garde l'accès. ends_at est l'heure de retour estimée, affichée aux visiteurs :
 * elle ne désactive rien d'elle-même. Les dates sont en heure locale de l'application (Y-m-d H:i:s).
 */
final class Maintenance
{
    public const DEFAULT_MESSAGE = 'Le site est en cours de maintenance. Merci de revenir un peu plus tard.';

    private static function settings(): SiteSettings
    {
        return SiteSettings::instance();
    }

    public static function enabled(): bool
    {
        return self::settings()->bool('maintenance.enabled');
    }

    /**
     * Maintenance en cours : activée et début atteint.
     */
    public static function active(): bool
    {
        if (! self::enabled()) {
            return false;
        }
        $start = self::startsAt();

        return $start === null || $start->getTimestamp() <= time();
    }

    /**
     * Maintenance activée mais programmée plus tard.
     */
    public static function scheduled(): bool
    {
        return self::enabled() && ! self::active();
    }

    public static function message(): string
    {
        $message = trim((string) self::settings()->get('maintenance.message'));

        return $message !== '' ? $message : self::DEFAULT_MESSAGE;
    }

    public static function startsAt(): ?\DateTimeImmutable
    {
        return self::date('maintenance.starts_at');
    }

    public static function endsAt(): ?\DateTimeImmutable
    {
        return self::date('maintenance.ends_at');
    }

    /**
     * Secondes avant le retour estimé (en-tête Retry-After), null si inconnu ou dépassé.
     */
    public static function retryAfter(): ?int
    {
        $end = self::endsAt();
        if ($end === null) {
            return null;
        }
        $seconds = $end->getTimestamp() - time();

        return $seconds > 0 ? $seconds : null;
    }

    /**
     * État exposé à l'API (application mobile) et aux vues.
     *
     * @return array{active: bool, scheduled: bool, message: string, starts_at: ?string, ends_at: ?string}
     */
    public static function state(): array
    {
        $enabled = self::enabled();

        return [
            'active'    => self::active(),
            'scheduled' => self::scheduled(),
            'message'   => $enabled ? self::message() : '',
            'starts_at' => $enabled ? self::startsAt()?->format(\DateTimeInterface::ATOM) : null,
            'ends_at'   => $enabled ? self::endsAt()?->format(\DateTimeInterface::ATOM) : null,
        ];
    }

    /**
     * Active la maintenance.
     */
    public static function enable(?string $message, ?\DateTimeInterface $startsAt, ?\DateTimeInterface $endsAt, ?int $userId = null): void
    {
        self::settings()->setMany([
            'maintenance.enabled'   => '1',
            'maintenance.message'   => $message !== null && trim($message) !== '' ? trim($message) : null,
            'maintenance.starts_at' => $startsAt?->format('Y-m-d H:i:s'),
            'maintenance.ends_at'   => $endsAt?->format('Y-m-d H:i:s'),
        ], $userId);
    }

    public static function disable(?int $userId = null): void
    {
        self::settings()->setMany([
            'maintenance.enabled'   => '0',
            'maintenance.starts_at' => null,
            'maintenance.ends_at'   => null,
        ], $userId);
    }

    private static function date(string $key): ?\DateTimeImmutable
    {
        $value = self::settings()->get($key);
        if ($value === null || $value === '') {
            return null;
        }
        try {
            return new \DateTimeImmutable($value, new \DateTimeZone((string) config('app.timezone')));
        } catch (\Exception) {
            return null;
        }
    }
}
