<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model as EloquentModel;
use Illuminate\Database\Query\Builder as QueryBuilder;

/**
 * Modèle de base.
 *
 * Modèle Eloquent standard, complété par des helpers sur le query builder qui renvoient
 * des tableaux associatifs (forme attendue par les contrôleurs et les vues).
 */
abstract class Model extends EloquentModel
{
    /** Les tables gèrent elles-mêmes created_at/updated_at (DEFAULT / ON UPDATE). */
    public $timestamps = false;

    protected $guarded = [];

    /**
     * Requête Eloquent sur la table du modèle, avec un alias optionnel (« sm » → space_members AS sm).
     */
    protected function q(?string $alias = null): Builder
    {
        $query = static::query();
        if ($alias !== null) {
            $query->from($this->getTable() . ' as ' . $alias);
        }

        return $query;
    }

    /**
     * Résultats d'une requête sous forme de tableaux associatifs (forme attendue par les vues).
     * Les attributs bruts sont renvoyés : $hidden et les accesseurs ne s'appliquent pas.
     *
     * @return list<array<string, mixed>>
     */
    public static function rows(Builder|QueryBuilder|Collection|iterable $source): array
    {
        if ($source instanceof Builder || $source instanceof QueryBuilder) {
            $source = $source->get();
        }

        $rows = [];
        foreach ($source as $item) {
            $rows[] = static::attributesOf($item);
        }

        return $rows;
    }

    /**
     * Premier résultat d'une requête en tableau associatif, ou null.
     */
    public static function row(Builder|QueryBuilder|EloquentModel|null $source): ?array
    {
        if ($source instanceof Builder || $source instanceof QueryBuilder) {
            $source = $source->first();
        }

        return $source === null ? null : static::attributesOf($source);
    }

    /**
     * Valeurs d'une colonne.
     *
     * @return list<mixed>
     */
    public static function column(Builder|QueryBuilder $query, string $column): array
    {
        return $query->pluck($column)->all();
    }

    /**
     * Page de résultats au format utilisé par les vues : data, total, page, perPage, lastPage.
     * Le total est compté sur $countQuery (sans jointures d'affichage) quand il est fourni.
     */
    public static function paginateRows(Builder|QueryBuilder $query, int $page, int $perPage, Builder|QueryBuilder|null $countQuery = null, int $minLastPage = 0): array
    {
        $page = max(1, $page);
        $counter = $countQuery ?? $query;
        $total = ($counter instanceof Builder ? $counter->toBase() : $counter)->getCountForPagination();

        return [
            'data'     => static::rows($query->forPage($page, $perPage)),
            'total'    => $total,
            'page'     => $page,
            'perPage'  => $perPage,
            'lastPage' => max($minLastPage, (int) ceil($total / $perPage)),
        ];
    }

    private static function attributesOf(mixed $item): array
    {
        return match (true) {
            $item instanceof EloquentModel => $item->getAttributes(),
            is_array($item) => $item,
            default => (array) $item,
        };
    }

    /**
     * Trouve un enregistrement par son ID.
     */
    public function findRow(int $id): ?array
    {
        return static::row($this->q()->whereKey($id));
    }

    /**
     * Retourne tous les enregistrements.
     */
    public function findAll(string $orderBy = 'id', string $direction = 'ASC'): array
    {
        return static::rows($this->q()->orderBy($orderBy, strtoupper($direction) === 'DESC' ? 'desc' : 'asc'));
    }

    /**
     * Trouve des enregistrements par critères.
     */
    public function findBy(array $criteria, string $orderBy = 'id', string $direction = 'ASC'): array
    {
        return static::rows($this->q()->where($criteria)->orderBy($orderBy, strtoupper($direction) === 'DESC' ? 'desc' : 'asc'));
    }

    /**
     * Trouve un seul enregistrement par critères.
     */
    public function findOneBy(array $criteria): ?array
    {
        return static::row($this->q()->where($criteria));
    }

    /**
     * Insère un enregistrement et retourne son ID.
     */
    public function insertRow(array $data): int
    {
        return (int) $this->q()->insertGetId($data);
    }

    /**
     * Met à jour un enregistrement par ID.
     */
    public function updateRow(int $id, array $data): bool
    {
        $this->q()->whereKey($id)->update($data);

        return true;
    }

    /**
     * Supprime un enregistrement par ID.
     */
    public function deleteRow(int $id): bool
    {
        $this->q()->whereKey($id)->delete();

        return true;
    }

    /**
     * Compte les enregistrements correspondant aux critères.
     */
    public function countWhere(array $criteria = []): int
    {
        return $this->q()->where($criteria)->count();
    }
}
