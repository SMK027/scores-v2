<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Paramètres du tableau à élimination directe d'une compétition (clé : competition_id).
 */
class CompetitionBracket extends Model
{
    protected $table = 'competition_brackets';

    protected $primaryKey = 'competition_id';

    public $incrementing = false;
}
