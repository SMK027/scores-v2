<?php

declare(strict_types=1);

namespace App\Support;

use LeoFranz\SupervisionClient\SupervisionClient;

/**
 * Client de supervision de Scores : pendant une prise de contrôle de compte, le compte transmis à la plateforme
 * est celui du membre du staff réel (session « impersonator_id »), pas celui de l'utilisateur ciblé.
 *
 * Sans cela, un superviseur raccordé à son propre compte staff pourrait valider les actions qu'il fait
 * en prenant le contrôle d'un autre compte : le refus « self_validation » ne s'appliquerait pas.
 * Même logique que User::getNameAttribute(), qui nomme le staff réel auprès des superviseurs.
 */
class ScoresSupervisionClient extends SupervisionClient
{
    public function currentAccount(): ?string
    {
        $account = parent::currentAccount();
        $impersonator = $account !== null && app()->bound('session') ? session('impersonator_id') : null;

        return $impersonator ? config('supervision.accounts.prefix', 'user:') . (int) $impersonator : $account;
    }
}
