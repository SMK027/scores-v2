<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Models\ActivityLog;
use App\Support\Features;
use App\Support\Maintenance;
use App\Support\SiteSettings;

/**
 * Administration — Réglages globaux du site : fonctionnalités activables et mode maintenance.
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

    /**
     * Formulaire du mode maintenance.
     */
    public function maintenance()
    {
        $this->checkAdminOrSuperAdmin();

        return $this->render('admin/maintenance', [
            'title'      => 'Mode maintenance',
            'activeMenu' => 'admin',
            'enabled'    => Maintenance::enabled(),
            'active'     => Maintenance::active(),
            'message'    => (string) SiteSettings::instance()->get('maintenance.message', ''),
            'startsAt'   => Maintenance::startsAt(),
            'endsAt'     => Maintenance::endsAt(),
            'defaultMessage' => Maintenance::DEFAULT_MESSAGE,
        ]);
    }

    /**
     * Active (immédiatement ou à une date) ou désactive la maintenance.
     */
    public function updateMaintenance()
    {
        $this->checkAdminOrSuperAdmin();

        $data = $this->getPostData(['action', 'message', 'starts_at', 'ends_at']);

        if ($data['action'] === 'disable') {
            Maintenance::disable($this->getCurrentUserId());
            ActivityLog::logAdmin('site.maintenance_off', $this->getCurrentUserId());
            $this->setFlash('success', 'Mode maintenance désactivé : le site est de nouveau ouvert.');
            $this->redirect('/admin/maintenance');
        }

        $startsAt = $this->parseDate($data['starts_at']);
        $endsAt = $this->parseDate($data['ends_at']);
        if ($startsAt === false || $endsAt === false) {
            $this->setFlash('danger', 'Date invalide.');
            $this->redirect('/admin/maintenance');
        }
        if ($startsAt !== null && $startsAt->getTimestamp() <= time()) {
            $startsAt = null; // Début passé : maintenance immédiate.
        }
        if ($endsAt !== null && $endsAt <= ($startsAt ?? new \DateTimeImmutable())) {
            $this->setFlash('danger', 'L\'heure de retour estimée doit être postérieure au début de la maintenance.');
            $this->redirect('/admin/maintenance');
        }

        Maintenance::enable(mb_substr($data['message'], 0, 2000), $startsAt, $endsAt, $this->getCurrentUserId());
        ActivityLog::logAdmin('site.maintenance_on', $this->getCurrentUserId(), null, null, [
            'starts_at' => $startsAt?->format('Y-m-d H:i'),
            'ends_at'   => $endsAt?->format('Y-m-d H:i'),
        ]);

        $this->setFlash('success', $startsAt
            ? 'Maintenance programmée le ' . $startsAt->format('d/m/Y à H:i') . '.'
            : 'Mode maintenance activé : le site est fermé au public.');
        $this->redirect('/admin/maintenance');
    }

    /**
     * Date d'un champ datetime-local (heure locale) : null si vide, false si invalide.
     */
    private function parseDate(string $value): \DateTimeImmutable|false|null
    {
        if ($value === '') {
            return null;
        }
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, new \DateTimeZone((string) config('app.timezone')));

        return $date ?: false;
    }
}
