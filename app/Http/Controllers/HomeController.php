<?php

declare(strict_types=1);

namespace App\Http\Controllers;


/**
 * Contrôleur de la page d'accueil.
 */
class HomeController extends Controller
{
    /**
     * Page d'accueil.
     */
    public function index()
    {
        if (is_authenticated()) {
            $this->redirect('/spaces');
        }

        return $this->render('home/index', [
            'title'           => 'Accueil',
            'metaDescription' => 'Scores : enregistrez vos parties de jeux entre amis, saisissez les scores manche par manche et suivez classements, statistiques et compétitions.',
        ]);
    }

    public function legal()
    {
        return $this->render('home/legal', [
            'title'           => 'Conditions Générales d\'Utilisation',
            'metaDescription' => 'Conditions générales d\'utilisation du service Scores.',
        ]);
    }
}
