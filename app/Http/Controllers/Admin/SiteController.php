<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Models\ActivityLog;
use App\Support\Features;
use App\Support\SiteSettings;

/**
 * Administration — Réglages globaux du site : fonctionnalités activables.
 * Réservé aux administrateurs (admin, superadmin).
 */
class SiteController extends AdminController
{
    /**
     * Liste des fonctionnalités et de leur état.
     */
    public function features()
    {
        $this->checkAdminOrSuperAdmin();

        $settings = SiteSettings::instance();
        $features = [];
        foreach (Features::ALL as $key => $meta) {
            $features[$key] = $meta + [
                'enabled' => Features::globallyEnabled($key),
                'message' => (string) $settings->get('feature.' . $key . '.message', ''),
            ];
        }

        return $this->render('admin/features', [
            'title'      => 'Fonctionnalités du site',
            'activeMenu' => 'admin',
            'features'   => $features,
        ]);
    }

    /**
     * Enregistre l'état des fonctionnalités.
     */
    public function updateFeatures()
    {
        $this->checkAdminOrSuperAdmin();

        $post = $this->request()->post();
        $enabled = is_array($post['enabled'] ?? null) ? $post['enabled'] : [];
        $messages = is_array($post['message'] ?? null) ? $post['message'] : [];

        $settings = SiteSettings::instance();
        $values = [];
        $changes = [];
        foreach (array_keys(Features::ALL) as $key) {
            $on = !empty($enabled[$key]);
            $message = mb_substr(trim((string) ($messages[$key] ?? '')), 0, 500);

            if ($on !== Features::globallyEnabled($key)) {
                $changes[$key] = $on ? 'enabled' : 'disabled';
            }
            $values['feature.' . $key] = $on ? '1' : '0';
            $values['feature.' . $key . '.message'] = $message !== '' ? $message : null;
        }

        $settings->setMany($values, $this->getCurrentUserId());

        if ($changes) {
            ActivityLog::logAdmin('site.features_update', $this->getCurrentUserId(), null, null, $changes);
        }

        $this->setFlash('success', 'Fonctionnalités mises à jour.');
        $this->redirect('/admin/features');
    }
}
