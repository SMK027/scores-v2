<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Modèle TicketCategory — catégories des tickets de contact, gérées par l'administration.
 *
 * Les tickets référencent la catégorie par son slug (immuable). Une catégorie utilisée ne peut
 * pas être supprimée : on la désactive, elle n'est alors plus proposée à la création.
 */
class TicketCategory extends Model
{
    protected $table = 'ticket_categories';

    private const MEMO_KEY = 'ticket_categories.ordered';

    /**
     * Toutes les catégories, ordonnées.
     *
     * @return list<array<string, mixed>>
     */
    public static function ordered(): array
    {
        // Mémorisé pour la requête en cours (plusieurs libellés par page).
        $attributes = request()->attributes;
        if (!$attributes->has(self::MEMO_KEY)) {
            $attributes->set(self::MEMO_KEY, static::rows(static::query()->orderBy('position')->orderBy('label')));
        }

        return $attributes->get(self::MEMO_KEY);
    }

    public static function flush(): void
    {
        request()->attributes->remove(self::MEMO_KEY);
    }

    /**
     * Catégories proposées à la création d'un ticket : slug => libellé.
     *
     * @return array<string, string>
     */
    public static function activeOptions(): array
    {
        $options = [];
        foreach (self::ordered() as $c) {
            if ($c['is_active']) {
                $options[$c['slug']] = $c['label'];
            }
        }

        return $options;
    }

    /**
     * Toutes les catégories (filtres, affichage) : slug => libellé.
     *
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return array_column(self::ordered(), 'label', 'slug');
    }

    /**
     * @return array<string, mixed>|null
     */
    public static function bySlug(string $slug): ?array
    {
        foreach (self::ordered() as $c) {
            if ($c['slug'] === $slug) {
                return $c;
            }
        }

        return null;
    }

    public static function label(string $slug): string
    {
        return self::bySlug($slug)['label'] ?? $slug;
    }

    public static function color(string $slug): string
    {
        return self::bySlug($slug)['color'] ?? '#6b7280';
    }

    public static function defaultPriority(string $slug): string
    {
        return self::bySlug($slug)['default_priority'] ?? 'normal';
    }

    /**
     * Nombre de tickets par catégorie : slug => total.
     *
     * @return array<string, int>
     */
    public static function usageCounts(): array
    {
        return array_map('intval', ContactTicket::query()
            ->selectRaw('category, COUNT(*) as total')
            ->groupBy('category')
            ->pluck('total', 'category')
            ->all());
    }

    /**
     * Forme exposée à l'API mobile.
     *
     * @return list<array{slug: string, label: string, description: ?string, color: string}>
     */
    public static function activeForApi(): array
    {
        $out = [];
        foreach (self::ordered() as $c) {
            if ($c['is_active']) {
                $out[] = ['slug' => $c['slug'], 'label' => $c['label'], 'description' => $c['description'], 'color' => $c['color']];
            }
        }

        return $out;
    }
}
