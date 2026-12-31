<?php

declare(strict_types=1);

namespace App\Models;

/**
 * Match d'un tableau à élimination directe (voir App\Services\Bracket).
 */
class BracketMatch extends Model
{
    protected $table = 'bracket_matches';
}
