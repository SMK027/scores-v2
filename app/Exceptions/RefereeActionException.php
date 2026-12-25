<?php

declare(strict_types=1);

namespace App\Exceptions;

/**
 * Action d'arbitrage refusée : message affichable et statut HTTP pour l'API.
 */
class RefereeActionException extends \DomainException
{
    public function __construct(string $message, public readonly int $status = 422, public readonly string $level = 'danger')
    {
        parent::__construct($message);
    }
}
