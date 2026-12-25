<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model as EloquentModel;
use Illuminate\Support\Facades\DB;
use PDO;
use PDOStatement;

/**
 * Modèle de base.
 *
 * Modèle Eloquent standard, complété par des helpers d'accès SQL qui renvoient des
 * tableaux associatifs (forme attendue par les contrôleurs et vues). Toutes les
 * requêtes passent par la connexion Laravel et utilisent des requêtes préparées.
 */
abstract class Model extends EloquentModel
{
    /** Les tables gèrent elles-mêmes created_at/updated_at (DEFAULT / ON UPDATE). */
    public $timestamps = false;

    protected $guarded = [];

    /**
     * PDO de la connexion Laravel courante (fetch mode associatif).
     */
    protected function pdo(): PDO
    {
        return $this->getConnection()->getPdo();
    }

    public function __get($key)
    {
        // Compatibilité : $this->db dans les requêtes SQL métier.
        if ($key === 'db') {
            return $this->pdo();
        }

        return parent::__get($key);
    }

    /**
     * Trouve un enregistrement par son ID.
     */
    public function findRow(int $id): ?array
    {
        $stmt = $this->sql("SELECT * FROM {$this->table} WHERE {$this->primaryKey} = :id LIMIT 1", ['id' => $id]);
        $result = $stmt->fetch();

        return $result ?: null;
    }

    /**
     * Retourne tous les enregistrements.
     */
    public function findAll(string $orderBy = 'id', string $direction = 'ASC'): array
    {
        $direction = strtoupper($direction) === 'DESC' ? 'DESC' : 'ASC';

        return $this->pdo()->query("SELECT * FROM {$this->table} ORDER BY {$orderBy} {$direction}")->fetchAll();
    }

    /**
     * Trouve des enregistrements par critères.
     */
    public function findBy(array $criteria, string $orderBy = 'id', string $direction = 'ASC'): array
    {
        $direction = strtoupper($direction) === 'DESC' ? 'DESC' : 'ASC';
        [$where, $params] = $this->buildWhere($criteria);

        return $this->sql("SELECT * FROM {$this->table} WHERE {$where} ORDER BY {$orderBy} {$direction}", $params)->fetchAll();
    }

    /**
     * Trouve un seul enregistrement par critères.
     */
    public function findOneBy(array $criteria): ?array
    {
        [$where, $params] = $this->buildWhere($criteria);
        $result = $this->sql("SELECT * FROM {$this->table} WHERE {$where} LIMIT 1", $params)->fetch();

        return $result ?: null;
    }

    /**
     * Insère un enregistrement et retourne son ID.
     */
    public function insertRow(array $data): int
    {
        return (int) DB::table($this->table)->insertGetId($data);
    }

    /**
     * Met à jour un enregistrement par ID.
     */
    public function updateRow(int $id, array $data): bool
    {
        DB::table($this->table)->where($this->primaryKey, $id)->update($data);

        return true;
    }

    /**
     * Supprime un enregistrement par ID.
     */
    public function deleteRow(int $id): bool
    {
        DB::table($this->table)->where($this->primaryKey, $id)->delete();

        return true;
    }

    /**
     * Compte les enregistrements correspondant aux critères.
     */
    public function countWhere(array $criteria = []): int
    {
        return DB::table($this->table)->where($criteria)->count();
    }

    /**
     * Exécute une requête préparée personnalisée.
     */
    protected function sql(string $sql, array $params = []): PDOStatement
    {
        $stmt = $this->pdo()->prepare($sql);
        $stmt->execute($params);

        return $stmt;
    }

    /**
     * @return array{0: string, 1: array<string, mixed>}
     */
    private function buildWhere(array $criteria): array
    {
        $conditions = [];
        $params = [];
        foreach ($criteria as $column => $value) {
            $conditions[] = "{$column} = :{$column}";
            $params[$column] = $value;
        }

        return [implode(' AND ', $conditions), $params];
    }
}
