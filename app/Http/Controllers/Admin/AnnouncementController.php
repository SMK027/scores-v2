<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Models\ActivityLog;
use App\Models\Announcement;

/**
 * Administration — Bandeaux d'annonce (site et application mobile).
 * Réservé aux administrateurs (admin, superadmin).
 */
class AnnouncementController extends AdminController
{
    private function model(): Announcement
    {
        return new Announcement();
    }

    public function index()
    {
        $this->checkAdminOrSuperAdmin();

        return $this->render('admin/announcements', [
            'title'         => 'Annonces',
            'activeMenu'    => 'admin',
            'announcements' => $this->model()->findAllForAdmin(),
        ]);
    }

    public function createForm()
    {
        $this->checkAdminOrSuperAdmin();

        return $this->renderForm(null);
    }

    public function create()
    {
        $this->checkAdminOrSuperAdmin();

        $data = $this->validated('/admin/announcements/create');
        $id = $this->model()->insertRow($data + ['created_by' => $this->getCurrentUserId()]);
        Announcement::flushCache();

        ActivityLog::logAdmin('announcement.create', $this->getCurrentUserId(), 'announcement', $id, [
            'type' => $data['type'], 'audience' => $data['audience'],
        ]);

        $this->setFlash('success', 'Annonce créée.');
        $this->redirect('/admin/announcements');
    }

    public function editForm(string $aid)
    {
        $this->checkAdminOrSuperAdmin();

        return $this->renderForm($this->findOrFail($aid));
    }

    public function update(string $aid)
    {
        $this->checkAdminOrSuperAdmin();
        $announcement = $this->findOrFail($aid);

        $data = $this->validated('/admin/announcements/' . $announcement['id'] . '/edit');
        $this->model()->updateRow((int) $announcement['id'], $data);
        Announcement::flushCache();

        ActivityLog::logAdmin('announcement.update', $this->getCurrentUserId(), 'announcement', (int) $announcement['id']);

        $this->setFlash('success', 'Annonce mise à jour.');
        $this->redirect('/admin/announcements');
    }

    public function toggle(string $aid)
    {
        $this->checkAdminOrSuperAdmin();
        $announcement = $this->findOrFail($aid);

        $active = !$announcement['is_active'];
        $this->model()->updateRow((int) $announcement['id'], ['is_active' => $active ? 1 : 0]);
        Announcement::flushCache();

        ActivityLog::logAdmin($active ? 'announcement.enable' : 'announcement.disable', $this->getCurrentUserId(), 'announcement', (int) $announcement['id']);

        $this->setFlash('success', $active ? 'Annonce réactivée.' : 'Annonce désactivée.');
        $this->redirect('/admin/announcements');
    }

    public function delete(string $aid)
    {
        $this->checkAdminOrSuperAdmin();
        $announcement = $this->findOrFail($aid);

        $this->model()->deleteRow((int) $announcement['id']);
        Announcement::flushCache();

        ActivityLog::logAdmin('announcement.delete', $this->getCurrentUserId(), 'announcement', (int) $announcement['id'], [
            'title' => $announcement['title'],
        ]);

        $this->setFlash('success', 'Annonce supprimée.');
        $this->redirect('/admin/announcements');
    }

    /**
     * @param array<string, mixed>|null $announcement
     */
    private function renderForm(?array $announcement)
    {
        return $this->render('admin/announcement_form', [
            'title'        => $announcement ? 'Modifier l\'annonce' : 'Nouvelle annonce',
            'activeMenu'   => 'admin',
            'announcement' => $announcement,
            'types'        => Announcement::TYPES,
            'audiences'    => Announcement::AUDIENCES,
        ]);
    }

    /**
     * @return array<string, mixed>
     */
    private function findOrFail(string $aid): array
    {
        $announcement = $this->model()->findRow((int) $aid);
        if (!$announcement) {
            $this->setFlash('danger', 'Annonce introuvable.');
            $this->redirect('/admin/announcements');
        }

        return $announcement;
    }

    /**
     * Valide le formulaire ; en cas d'erreur, retour au formulaire avec la saisie.
     *
     * @return array<string, mixed>
     */
    private function validated(string $formUrl): array
    {
        $d = $this->getPostData(['title', 'message', 'type', 'audience', 'link_url', 'link_label', 'starts_at', 'ends_at']);
        $errors = [];

        if ($d['message'] === '' || mb_strlen($d['message']) > 2000) {
            $errors[] = 'Le message est requis (2000 caractères max.).';
        }
        if (mb_strlen($d['title']) > 150) {
            $errors[] = 'Le titre ne doit pas dépasser 150 caractères.';
        }
        if (!array_key_exists($d['type'], Announcement::TYPES)) {
            $errors[] = 'Type d\'annonce invalide.';
        }
        if (!array_key_exists($d['audience'], Announcement::AUDIENCES)) {
            $errors[] = 'Public visé invalide.';
        }
        // Lien interne (/...) ou http(s) uniquement : pas de javascript: ni de data:.
        if ($d['link_url'] !== '' && !preg_match('#^(/(?!/)|https?://)#i', $d['link_url'])) {
            $errors[] = 'Le lien doit commencer par / ou par http(s)://.';
        }
        if (mb_strlen($d['link_url']) > 500 || mb_strlen($d['link_label']) > 100) {
            $errors[] = 'Lien ou libellé du lien trop long.';
        }

        $startsAt = $this->parseDate($d['starts_at']);
        $endsAt = $this->parseDate($d['ends_at']);
        if ($startsAt === false || $endsAt === false) {
            $errors[] = 'Date invalide.';
        } elseif ($startsAt !== null && $endsAt !== null && $endsAt <= $startsAt) {
            $errors[] = 'La fin de diffusion doit être postérieure au début.';
        }

        if ($errors) {
            $this->setFlash('danger', implode(' ', $errors));
            $this->redirect($formUrl);
        }

        return [
            'title'       => $d['title'] !== '' ? $d['title'] : null,
            'message'     => $d['message'],
            'type'        => $d['type'],
            'audience'    => $d['audience'],
            'link_url'    => $d['link_url'] !== '' ? $d['link_url'] : null,
            'link_label'  => $d['link_url'] !== '' && $d['link_label'] !== '' ? $d['link_label'] : null,
            'dismissible' => isset($this->request()->post()['dismissible']) ? 1 : 0,
            'is_active'   => isset($this->request()->post()['is_active']) ? 1 : 0,
            'starts_at'   => $startsAt ? $startsAt->format('Y-m-d H:i:s') : null,
            'ends_at'     => $endsAt ? $endsAt->format('Y-m-d H:i:s') : null,
        ];
    }

    /**
     * Champ datetime-local (heure locale) : null si vide, false si invalide.
     */
    private function parseDate(string $value): \DateTimeImmutable|false|null
    {
        if ($value === '') {
            return null;
        }

        return \DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $value, new \DateTimeZone((string) config('app.timezone'))) ?: false;
    }
}
