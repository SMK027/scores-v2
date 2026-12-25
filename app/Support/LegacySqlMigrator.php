<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Database\Connection;
use Illuminate\Support\Facades\DB;
use PDOException;

/**
 * Applique les fichiers SQL historiques (database/legacy/*.sql) qui ne figurent pas
 * encore dans la table de suivi `migrations` de l'ancienne application.
 *
 * - Base neuve : tout le schéma est créé.
 * - Base existante à jour : aucune action.
 * - Base existante en retard : seuls les fichiers manquants sont appliqués.
 */
class LegacySqlMigrator
{
    /** Codes d'erreur MySQL/MariaDB tolérés (idempotence). */
    private const IGNORABLE_ERRORS = [
        '1060', // Duplicate column name
        '1061', // Duplicate key name
        '1062', // Duplicate entry
        '1068', // Multiple primary key
        '1050', // Table already exists
    ];

    /**
     * @return list<string> Fichiers appliqués
     */
    public static function run(?Connection $connection = null, ?callable $output = null): array
    {
        $connection ??= DB::connection();
        $pdo = $connection->getPdo();
        $output ??= static fn (string $line) => null;

        $pdo->exec("
            CREATE TABLE IF NOT EXISTS `migrations` (
                `id` INT AUTO_INCREMENT PRIMARY KEY,
                `filename` VARCHAR(255) NOT NULL UNIQUE,
                `applied_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
        ");

        $applied = array_flip($pdo->query('SELECT filename FROM migrations')->fetchAll(\PDO::FETCH_COLUMN));

        $files = glob(database_path('legacy/*.sql')) ?: [];
        sort($files);

        $done = [];
        foreach ($files as $file) {
            $filename = basename($file);
            if (isset($applied[$filename])) {
                continue;
            }

            foreach (self::splitStatements((string) file_get_contents($file)) as $statement) {
                $statement = trim($statement);
                if ($statement === '' || $statement === ';') {
                    continue;
                }

                try {
                    $pdo->exec($statement);
                } catch (PDOException $e) {
                    $code = (string) ($e->errorInfo[1] ?? '0');
                    if (! in_array($code, self::IGNORABLE_ERRORS, true)) {
                        throw new \RuntimeException("Migration SQL {$filename} en échec : {$e->getMessage()}", 0, $e);
                    }
                    $output("WARN {$filename} : ".($e->errorInfo[2] ?? $e->getMessage()).' (ignoré)');
                }
            }

            $pdo->prepare('INSERT INTO migrations (filename) VALUES (:f)')->execute(['f' => $filename]);
            $output("OK {$filename}");
            $done[] = $filename;
        }

        return $done;
    }

    public static function splitStatements(string $sql): array
    {
        // Normaliser les blocs DELIMITER // ... // pour compatibilité PDO
        $sql = self::preprocessDelimiters($sql);

        $statements = [];
        $current = '';
        $inSingleQuote = false;
        $inDoubleQuote = false;
        $inLineComment = false;
        $inBlockComment = false;
        $len = strlen($sql);

        for ($i = 0; $i < $len; $i++) {
            $char = $sql[$i];
            $next = ($i + 1 < $len) ? $sql[$i + 1] : '';

            // Gestion des commentaires de bloc
            if (!$inSingleQuote && !$inDoubleQuote && !$inLineComment) {
                if ($inBlockComment) {
                    $current .= $char;
                    if ($char === '*' && $next === '/') {
                        $current .= '/';
                        $i++;
                        $inBlockComment = false;
                    }
                    continue;
                }
                if ($char === '/' && $next === '*') {
                    $current .= '/*';
                    $i++;
                    $inBlockComment = true;
                    continue;
                }
            }

            // Gestion des commentaires de ligne
            if (!$inSingleQuote && !$inDoubleQuote && !$inBlockComment) {
                if ($inLineComment) {
                    if ($char === "\n") {
                        $inLineComment = false;
                        $current .= $char;
                    }
                    continue;
                }
                if ($char === '-' && $next === '-') {
                    $inLineComment = true;
                    continue;
                }
            }

            // Gestion des quotes
            if (!$inBlockComment && !$inLineComment) {
                if ($char === "'" && !$inDoubleQuote) {
                    if ($inSingleQuote && $next === "'") {
                        $current .= "''";
                        $i++;
                        continue;
                    }
                    $inSingleQuote = !$inSingleQuote;
                } elseif ($char === '"' && !$inSingleQuote) {
                    $inDoubleQuote = !$inDoubleQuote;
                }
            }

            // Séparateur de statement
            if ($char === ';' && !$inSingleQuote && !$inDoubleQuote && !$inBlockComment && !$inLineComment) {
                $trimmed = trim($current);
                if ($trimmed !== '') {
                    // Restaurer les ';' protégés dans les blocs DELIMITER (ex: corps de procédure)
                    $statements[] = str_replace("\x01", ';', $trimmed);
                }
                $current = '';
                continue;
            }

            $current .= $char;
        }

        $trimmed = trim($current);
        if ($trimmed !== '') {
            $statements[] = str_replace("\x01", ';', $trimmed);
        }

        return $statements;
    }

    /**
     * Prétraite les blocs DELIMITER pour compatibilité PDO.
     *
     * Les instructions DELIMITER // ... // sont converties en statements ;-terminés.
     * Les ';' internes au bloc sont temporairement remplacés par \x01 pour éviter
     * un découpage prématuré par splitStatements().
     */
    private static function preprocessDelimiters(string $sql): string
    {
        $lines  = explode("\n", $sql);
        $output = [];
        $customDelim = null; // null = mode normal ';'
        $buffer = [];

        foreach ($lines as $line) {
            $rtrimmed = rtrim($line);

            // Détecter une directive DELIMITER
            if (preg_match('/^\s*DELIMITER\s+(\S+)\s*$/i', $rtrimmed, $m)) {
                $newDelim = $m[1];
                if ($newDelim === ';') {
                    // Retour au mode normal : vider le buffer si nécessaire
                    if (!empty($buffer)) {
                        $block = implode("\n", $buffer);
                        $block = str_replace(';', "\x01", $block);
                        $output[] = $block . ';';
                        $buffer = [];
                    }
                    $customDelim = null;
                } else {
                    $customDelim = $newDelim;
                }
                continue; // Ignorer la ligne DELIMITER elle-même
            }

            if ($customDelim === null) {
                // Mode normal : passer la ligne telle quelle
                $output[] = $line;
            } else {
                // Mode délimiteur custom : accumuler jusqu'au délimiteur
                $escapedDelim = preg_quote($customDelim, '/');
                if (preg_match('/' . $escapedDelim . '\s*$/', $rtrimmed)) {
                    // Ligne terminatrice : retirer le délimiteur et vider le buffer
                    $cleanLine = rtrim(preg_replace('/' . $escapedDelim . '\s*$/', '', $rtrimmed));
                    if ($cleanLine !== '') {
                        $buffer[] = $cleanLine;
                    }
                    $block = implode("\n", $buffer);
                    $block = str_replace(';', "\x01", $block);
                    $output[] = $block . ';';
                    $buffer = [];
                } else {
                    $buffer[] = $line;
                }
            }
        }

        // Buffer résiduel (fichier mal terminé)
        if (!empty($buffer)) {
            $output[] = implode("\n", $buffer);
        }

        return implode("\n", $output);
    }
}
