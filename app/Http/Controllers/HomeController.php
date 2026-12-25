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
            'title' => 'Accueil',
        ]);
    }

    public function legal()
    {
        return $this->render('home/legal', [
            'title' => 'Conditions Générales d\'Utilisation',
        ]);
    }
}
