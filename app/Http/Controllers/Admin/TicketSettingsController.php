<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Models\ActivityLog;
use App\Models\ContactTicket;
use App\Models\TicketCategory;
use App\Models\TicketTag;
use Illuminate\Support\Str;

/**
 * Administration — Catégories et étiquettes des tickets de contact.
 * Réservé aux administrateurs (admin, superadmin) ; les modérateurs les utilisent pour trier les tickets.
 */
class TicketSettingsController extends AdminController
{
    private const URL = '/admin/ticket-settings';

    public function index()
    {
        $this->checkAdminOrSuperAdmin();

        return $this->render('admin/ticket_settings', [
            'title'      => 'Catégories et étiquettes des tickets',
            'activeMenu' => 'admin',
            'categories' => TicketCategory::ordered(),
            'usage'      => TicketCategory::usageCounts(),
            'tags'       => (new TicketTag())->findAllWithUsage(),
            'priorities' => ContactTicket::PRIORITIES,
        ]);
    }

    // ─── Catégories ─────────────────────────────────────────────────────────

    public function createCategory()
    {
        $this->checkAdminOrSuperAdmin();

        $data = $this->categoryData();
        $slug = Str::slug($data['label'], '_');
        if ($slug === '') {
            $this->fail('Libellé invalide.');
        }
        // Slug unique : suffixe numérique si déjà pris.
        $base = mb_substr($slug, 0, 60);
        for ($slug = $base, $n = 2; TicketCategory::bySlug($slug) !== null; $n++) {
            $slug = $base . '_' . $n;
        }

        $position = (int) TicketCategory::query()->max('position') + 1;
        $id = (new TicketCategory())->insertRow($data + ['slug' => $slug, 'position' => $position]);
        TicketCategory::flush();

        ActivityLog::logAdmin('ticket_category.create', $this->getCurrentUserId(), 'ticket_category', $id, ['slug' => $slug]);
        $this->done('Catégorie « ' . $data['label'] . ' » créée.');
    }

    public function updateCategory(string $cid)
    {
        $this->checkAdminOrSuperAdmin();
        $category = $this->findCategory($cid);

        $data = $this->categoryData();
        $data['position'] = max(0, min(999, (int) ($this->request()->post()['position'] ?? $category['position'])));
        $data['is_active'] = isset($this->request()->post()['is_active']) ? 1 : 0;

        (new TicketCategory())->updateRow((int) $category['id'], $data);
        TicketCategory::flush();

        ActivityLog::logAdmin('ticket_category.update', $this->getCurrentUserId(), 'ticket_category', (int) $category['id'], ['slug' => $category['slug']]);
        $this->done('Catégorie mise à jour.');
    }

    public function deleteCategory(string $cid)
    {
        $this->checkAdminOrSuperAdmin();
        $category = $this->findCategory($cid);

        $used = TicketCategory::usageCounts()[$category['slug']] ?? 0;
        if ($used > 0) {
            $this->fail('Cette catégorie est utilisée par ' . $used . ' ticket(s) : désactivez-la plutôt que de la supprimer.');
        }
        if (count(TicketCategory::activeOptions()) <= 1 && $category['is_active']) {
            $this->fail('Il doit rester au moins une catégorie active.');
        }

        (new TicketCategory())->deleteRow((int) $category['id']);
        TicketCategory::flush();

        ActivityLog::logAdmin('ticket_category.delete', $this->getCurrentUserId(), 'ticket_category', (int) $category['id'], ['slug' => $category['slug']]);
        $this->done('Catégorie supprimée.');
    }

    // ─── Étiquettes ─────────────────────────────────────────────────────────

    public function createTag()
    {
        $this->checkAdminOrSuperAdmin();

        $data = $this->tagData();
        if (TicketTag::query()->where('name', $data['name'])->exists()) {
            $this->fail('Cette étiquette existe déjà.');
        }

        $id = (new TicketTag())->insertRow($data);
        ActivityLog::logAdmin('ticket_tag.create', $this->getCurrentUserId(), 'ticket_tag', $id, ['name' => $data['name']]);
        $this->done('Étiquette « ' . $data['name'] . ' » créée.');
    }

    public function updateTag(string $tid)
    {
        $this->checkAdminOrSuperAdmin();
        $tag = $this->findTag($tid);

        $data = $this->tagData();
        if (TicketTag::query()->where('name', $data['name'])->where('id', '!=', $tag['id'])->exists()) {
            $this->fail('Cette étiquette existe déjà.');
        }

        (new TicketTag())->updateRow((int) $tag['id'], $data);
        ActivityLog::logAdmin('ticket_tag.update', $this->getCurrentUserId(), 'ticket_tag', (int) $tag['id'], ['name' => $data['name']]);
        $this->done('Étiquette mise à jour.');
    }

    public function deleteTag(string $tid)
    {
        $this->checkAdminOrSuperAdmin();
        $tag = $this->findTag($tid);

        // Retirée des tickets par la contrainte ON DELETE CASCADE de contact_ticket_tag.
        (new TicketTag())->deleteRow((int) $tag['id']);
        ActivityLog::logAdmin('ticket_tag.delete', $this->getCurrentUserId(), 'ticket_tag', (int) $tag['id'], ['name' => $tag['name']]);
        $this->done('Étiquette supprimée.');
    }

    // ─── Outils ─────────────────────────────────────────────────────────────

    /**
     * @return array{label: string, description: ?string, color: string, default_priority: string}
     */
    private function categoryData(): array
    {
        $d = $this->getPostData(['label', 'description', 'color', 'default_priority']);

        if ($d['label'] === '' || mb_strlen($d['label']) > 100) {
            $this->fail('Le libellé est requis (100 caractères max.).');
        }
        if (mb_strlen($d['description']) > 255) {
            $this->fail('La description ne doit pas dépasser 255 caractères.');
        }
        if (!array_key_exists($d['default_priority'], ContactTicket::PRIORITIES)) {
            $this->fail('Priorité invalide.');
        }

        return [
            'label'            => $d['label'],
            'description'      => $d['description'] !== '' ? $d['description'] : null,
            'color'            => $this->color($d['color']),
            'default_priority' => $d['default_priority'],
        ];
    }

    /**
     * @return array{name: string, color: string}
     */
    private function tagData(): array
    {
        $d = $this->getPostData(['name', 'color']);
        if ($d['name'] === '' || mb_strlen($d['name']) > 50) {
            $this->fail('Le nom de l\'étiquette est requis (50 caractères max.).');
        }

        return ['name' => $d['name'], 'color' => $this->color($d['color'])];
    }

    private function color(string $value): string
    {
        return preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? strtolower($value) : '#6b7280';
    }

    /**
     * @return array<string, mixed>
     */
    private function findCategory(string $cid): array
    {
        return (new TicketCategory())->findRow((int) $cid) ?? $this->fail('Catégorie introuvable.');
    }

    /**
     * @return array<string, mixed>
     */
    private function findTag(string $tid): array
    {
        return (new TicketTag())->findRow((int) $tid) ?? $this->fail('Étiquette introuvable.');
    }

    private function fail(string $message): never
    {
        $this->setFlash('danger', $message);
        $this->redirect(self::URL);
    }

    private function done(string $message): never
    {
        $this->setFlash('success', $message);
        $this->redirect(self::URL);
    }
}
