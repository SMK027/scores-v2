<?php

declare(strict_types=1);

/**
 * Fonctions d'aide globales de l'application.
 * e(), csrf_field(), csrf_token() et url() sont fournis par Laravel.
 */

/**
 * Retourne l'adresse IP réelle du client (derrière proxy / reverse proxy / Docker).
 */
function get_client_ip(): string
{
    $request = request();

    $forwarded = (string) $request->server('HTTP_X_FORWARDED_FOR', '');
    if ($forwarded !== '') {
        // La première IP est celle du client original
        $clientIp = trim(explode(',', $forwarded)[0]);
        if (filter_var($clientIp, FILTER_VALIDATE_IP)) {
            return $clientIp;
        }
    }

    $realIp = (string) $request->server('HTTP_X_REAL_IP', '');
    if ($realIp !== '' && filter_var($realIp, FILTER_VALIDATE_IP)) {
        return $realIp;
    }

    $ip = (string) $request->server('REMOTE_ADDR', '127.0.0.1');

    // En développement Docker : la gateway (172.x.x.1) représente le host local
    if (preg_match('/^172\.(1[6-9]|2[0-9]|3[01])\.\d+\.1$/', $ip)) {
        return '127.0.0.1';
    }

    return $ip;
}

/**
 * Vérifie si l'utilisateur est connecté.
 */
function is_authenticated(): bool
{
    return auth()->check();
}

/**
 * Retourne l'ID de l'utilisateur connecté.
 */
function current_user_id(): ?int
{
    $id = auth()->id();

    return $id !== null ? (int) $id : null;
}

/**
 * Retourne le nom de l'utilisateur connecté.
 */
function current_username(): string
{
    return (string) (auth()->user()?->username ?? '');
}

/**
 * Retourne l'avatar de l'utilisateur connecté.
 */
function current_avatar(): string
{
    return (string) (auth()->user()?->avatar ?? '');
}

/**
 * Retourne le rôle global de l'utilisateur connecté.
 */
function current_global_role(): string
{
    return (string) (auth()->user()?->global_role ?? 'user');
}

/**
 * Formate une date pour l'affichage.
 */
function format_date(?string $date, string $format = 'd/m/Y H:i'): string
{
    if (!$date) {
        return '-';
    }
    $dt = new DateTime($date);
    return $dt->format($format);
}

/**
 * Formate une date relative (il y a X minutes, etc.).
 */
function time_ago(?string $date): string
{
    if (!$date) {
        return '-';
    }

    $now = new DateTime();
    $then = new DateTime($date);
    $diff = $now->diff($then);

    if ($diff->y > 0) {
        return "il y a {$diff->y} an" . ($diff->y > 1 ? 's' : '');
    }
    if ($diff->m > 0) {
        return "il y a {$diff->m} mois";
    }
    if ($diff->d > 0) {
        return "il y a {$diff->d} jour" . ($diff->d > 1 ? 's' : '');
    }
    if ($diff->h > 0) {
        return "il y a {$diff->h} heure" . ($diff->h > 1 ? 's' : '');
    }
    if ($diff->i > 0) {
        return "il y a {$diff->i} minute" . ($diff->i > 1 ? 's' : '');
    }
    return "à l'instant";
}

/**
 * Traduit un statut de partie.
 */
function game_status_label(string $status): string
{
    return match ($status) {
        'pending'     => 'En attente',
        'in_progress' => 'En cours',
        'paused'      => 'En pause',
        'completed'   => 'Terminée',
        default       => $status,
    };
}

/**
 * Retourne la classe CSS pour un statut de partie.
 */
function game_status_class(string $status): string
{
    return match ($status) {
        'pending'     => 'badge-secondary',
        'in_progress' => 'badge-success',
        'paused'      => 'badge-warning',
        'completed'   => 'badge-primary',
        default       => 'badge-secondary',
    };
}

/**
 * Traduit une condition de victoire.
 */
function win_condition_label(string $condition): string
{
    return match ($condition) {
        'highest_score' => 'Score le plus élevé',
        'lowest_score'  => 'Score le plus bas',
        'win_loss'      => 'Victoire/Défaite',
        'ranking'       => 'Classement',
        default         => $condition,
    };
}

/**
 * Traduit un rôle d'espace.
 */
function space_role_label(string $role): string
{
    return match ($role) {
        'admin'   => 'Administrateur',
        'manager' => 'Gestionnaire',
        'member'  => 'Membre',
        'guest'   => 'Invité',
        default   => $role,
    };
}

/**
 * Traduit un rôle global.
 */
function global_role_label(string $role): string
{
    return match ($role) {
        'superadmin' => 'Super Admin',
        'admin'      => 'Administrateur',
        'moderator'  => 'Modérateur',
        'user'       => 'Utilisateur',
        default      => $role,
    };
}

/**
 * Tronque un texte à une longueur donnée.
 */
function truncate(string $text, int $length = 100, string $suffix = '...'): string
{
    if (mb_strlen($text) <= $length) {
        return $text;
    }
    return mb_substr($text, 0, $length) . $suffix;
}

/**
 * Formate une durée en secondes en format lisible (ex: 1h 23min 45s).
 */
function format_duration(int $seconds): string
{
    if ($seconds <= 0) {
        return '0s';
    }

    $hours = intdiv($seconds, 3600);
    $minutes = intdiv($seconds % 3600, 60);
    $secs = $seconds % 60;

    $parts = [];
    if ($hours > 0) {
        $parts[] = "{$hours}h";
    }
    if ($minutes > 0) {
        $parts[] = "{$minutes}min";
    }
    if ($secs > 0 || empty($parts)) {
        $parts[] = "{$secs}s";
    }

    return implode(' ', $parts);
}

/**
 * Traduit un statut de manche.
 */
function round_status_label(string $status): string
{
    return match ($status) {
        'in_progress' => 'En cours',
        'paused'      => 'En pause',
        'completed'   => 'Terminée',
        default       => $status,
    };
}

/**
 * Retourne la classe CSS pour un statut de manche.
 */
function round_status_class(string $status): string
{
    return match ($status) {
        'in_progress' => 'badge-info',
        'paused'      => 'badge-warning',
        'completed'   => 'badge-success',
        default       => 'badge-secondary',
    };
}
