<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Models\GameType;
use App\Http\Requests\GameTypeRequest;
use App\Models\ActivityLog;

/**
 * Administration — Types de jeu globaux.
 */
class GameTypeController extends AdminController
{
    /**
     * Liste des types de jeux globaux.
     */
    public function globalGameTypes()
    {
        $this->checkAdminOrSuperAdmin();

        $gameTypeModel = new GameType();
        $gameTypes = $gameTypeModel->findGlobal();

        return $this->render('admin/global_game_types', [
            'title'      => 'Types de jeux globaux',
            'activeMenu' => 'admin',
            'gameTypes'  => $gameTypes,
        ]);
    }

    /**
     * Formulaire de création d'un type de jeu global.
     */
    public function globalGameTypeCreateForm()
    {
        $this->checkAdminOrSuperAdmin();

        return $this->render('admin/global_game_type_form', [
            'title'      => 'Nouveau type de jeu global',
            'activeMenu' => 'admin',
            'gameType'   => null,
        ]);
    }

    /**
     * Crée un type de jeu global.
     */
    public function createGlobalGameType()
    {
        $this->checkAdminOrSuperAdmin();

        $data = $this->form(GameTypeRequest::class)->values();

        (new GameType())->insertRow(['space_id' => null, 'is_global' => 1] + $data);

        ActivityLog::logAdmin('global_game_type.create', $this->getCurrentUserId(), 'game_type', null, ['name' => $data['name']]);

        $this->setFlash('success', 'Type de jeu global créé.');
        $this->redirect('/admin/game-types');
    }

    /**
     * Formulaire d'édition d'un type de jeu global.
     */
    public function globalGameTypeEditForm(string $gtid)
    {
        $this->checkAdminOrSuperAdmin();

        $gameTypeModel = new GameType();
        $gameType = $gameTypeModel->findRow((int) $gtid);

        if (!$gameType || empty($gameType['is_global'])) {
            $this->setFlash('danger', 'Type de jeu global introuvable.');
            $this->redirect('/admin/game-types');
            return;
        }

        return $this->render('admin/global_game_type_form', [
            'title'      => 'Modifier le type de jeu global',
            'activeMenu' => 'admin',
            'gameType'   => $gameType,
        ]);
    }

    /**
     * Met à jour un type de jeu global.
     */
    public function updateGlobalGameType(string $gtid)
    {
        $this->checkAdminOrSuperAdmin();

        $gameTypeModel = new GameType();
        $gameType = $gameTypeModel->findRow((int) $gtid);

        if (!$gameType || empty($gameType['is_global'])) {
            $this->setFlash('danger', 'Type de jeu global introuvable.');
            $this->redirect('/admin/game-types');
            return;
        }

        $data = $this->form(GameTypeRequest::class)->values();

        $gameTypeModel->updateRow((int) $gtid, $data);

        ActivityLog::logAdmin('global_game_type.update', $this->getCurrentUserId(), 'game_type', (int) $gtid, ['name' => $data['name']]);

        $this->setFlash('success', 'Type de jeu global mis à jour.');
        $this->redirect('/admin/game-types');
    }

    /**
     * Supprime un type de jeu global.
     */
    public function deleteGlobalGameType(string $gtid)
    {
        $this->checkAdminOrSuperAdmin();

        $gameTypeModel = new GameType();
        $gameType = $gameTypeModel->findRow((int) $gtid);

        if (!$gameType || empty($gameType['is_global'])) {
            $this->setFlash('danger', 'Type de jeu global introuvable.');
            $this->redirect('/admin/game-types');
            return;
        }

        ActivityLog::logAdmin('global_game_type.delete', $this->getCurrentUserId(), 'game_type', (int) $gtid, ['name' => $gameType['name']]);

        $gameTypeModel->deleteRow((int) $gtid);
        $this->setFlash('success', 'Type de jeu global supprimé.');
        $this->redirect('/admin/game-types');
    }
}
