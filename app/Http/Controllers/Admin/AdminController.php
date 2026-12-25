<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Player;
use App\Models\Space;
use App\Models\User;
use App\Support\SpaceAccess;

/**
 * Base des contrôleurs d'administration globale (superadmin, admin, moderator).
 * Les routes /admin sont déjà réservées au personnel global (middleware role) ;
 * checkAdmin() et checkAdminOrSuperAdmin() affinent par action.
 */
abstract class AdminController extends Controller
{
    protected User $userModel;
    protected Space $spaceModel;
    protected Player $playerModel;

    public function __construct()
    {
        $this->userModel  = new User();
        $this->spaceModel = new Space();
        $this->playerModel = new Player();
    }

    /**
     * Vérifie l'accès admin global.
     */
    protected function checkAdmin(): void
    {
        $this->requireAuth();
        if (!SpaceAccess::isGlobalStaff()) {
            $this->setFlash('danger', 'Accès réservé aux administrateurs.');
            $this->redirect('/');
        }
    }

    /**
     * Vérifie que l'utilisateur est admin ou superadmin global.
     */
    protected function checkAdminOrSuperAdmin(): void
    {
        $this->requireAuth();
        $role = current_global_role();
        if (!in_array($role, ['superadmin', 'admin'], true)) {
            $this->setFlash('danger', 'Accès réservé aux administrateurs.');
            $this->redirect('/');
        }
    }
}
