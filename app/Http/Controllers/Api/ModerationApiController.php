<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api;

use App\Models\ActivityLog;
use App\Models\ContactMessage;
use App\Models\ContactTicket;
use App\Models\TicketCategory;
use App\Models\TicketTag;
use App\Models\User;
use App\Security\TwoFactor;
use App\Services\TicketTriage;
use App\Support\SpaceAccess;

/**
 * Tickets de contact de tous les espaces, pour le staff global depuis l'appli mobile :
 * liste filtrée, réponse, statut et tri (mêmes règles que Admin\ContactController).
 * Comme l'administration web, exige la double authentification pour les rôles concernés.
 */
class ModerationApiController extends ApiController
{
    private function requireStaff(): void
    {
        $this->requireAuth();
        if (!SpaceAccess::isGlobalStaff()) {
            $this->error('Accès réservé au staff du site.', 403);
        }
        if (TwoFactor::isRequiredFor($this->userPayload['global_role'] ?? null) && !TwoFactor::isEnabled((int) $this->userId)) {
            $this->error('Activez la double authentification pour accéder à la modération.', 403);
        }
    }

    /** @return array<string, mixed> */
    private function ticket(string $tid): array
    {
        $ticket = (new ContactTicket())->findWithDetails((int) $tid);
        if (!$ticket) {
            $this->error('Ticket introuvable.', 404);
        }

        return $ticket;
    }

    /** Valeurs proposées dans les filtres et le formulaire de tri. */
    private function options(): array
    {
        $pairs = static fn (array $map): array => array_map(static fn ($k, $v): array => ['value' => (string) $k, 'label' => (string) $v], array_keys($map), $map);

        return [
            'statuses'   => $pairs(ContactTicket::STATUSES),
            'priorities' => $pairs(ContactTicket::PRIORITIES),
            'categories' => array_map(static fn ($slug, $label): array => ['value' => (string) $slug, 'label' => (string) $label, 'color' => TicketCategory::color((string) $slug)],
                array_keys(TicketCategory::labels()), TicketCategory::labels()),
            'tags'       => array_map(static fn (array $t): array => ['id' => (int) $t['id'], 'name' => (string) $t['name'], 'color' => $t['color'] ?? null],
                (new TicketTag())->findAllOrdered()),
            'staff'      => array_map(static fn ($id, $name): array => ['id' => (int) $id, 'username' => (string) $name],
                array_keys(TicketTriage::staffMembers()), TicketTriage::staffMembers()),
        ];
    }

    /** @param array<string, mixed> $ticket */
    private function present(array $ticket): array
    {
        $ticket['category_label'] = TicketCategory::label((string) $ticket['category']);
        $ticket['category_color'] = TicketCategory::color((string) $ticket['category']);
        if (!isset($ticket['tags']) || !is_array($ticket['tags'])) {
            $ticket['tags'] = TicketTag::forTickets([(int) $ticket['id']])[(int) $ticket['id']] ?? [];
        }

        return $ticket;
    }

    private function detail(string $tid): never
    {
        $ticket = $this->ticket($tid);
        $this->json([
            'success'  => true,
            'ticket'   => $this->present($ticket),
            'messages' => (new ContactMessage())->findByTicket((int) $tid),
            'options'  => $this->options(),
        ]);
    }

    /**
     * GET /api/moderation/tickets?status=&category=&priority=&assignee=(me|none|id)&tag=&page=
     */
    public function index()
    {
        $this->requireStaff();
        $query = $this->request()->query();
        $filters = [];
        foreach (['status', 'category', 'priority', 'assignee', 'tag'] as $key) {
            $filters[$key] = is_scalar($query[$key] ?? null) ? trim((string) $query[$key]) : '';
        }
        $model = new ContactTicket();
        $result = $model->findForAdmin($filters, max(1, (int) ($query['page'] ?? 1)), 30, $this->userId);
        $result['data'] = array_map(fn (array $t): array => $this->present($t), $result['data']);

        $this->json(['success' => true, ...$result, 'summary' => $model->openSummary(), 'options' => $this->options()]);
    }

    /**
     * GET /api/moderation/tickets/{tid}
     */
    public function show(string $tid)
    {
        $this->requireStaff();
        $this->detail($tid);
    }

    /**
     * POST /api/moderation/tickets/{tid}/reply — body { body }
     */
    public function reply(string $tid)
    {
        $this->requireStaff();
        $ticket = $this->ticket($tid);
        if ($ticket['status'] === 'closed') {
            $this->error('Ce ticket est fermé.', 409);
        }
        $body = trim((string) ($this->getJsonBody()['body'] ?? ''));
        if ($body === '') {
            $this->error('Le message ne peut pas être vide.');
        }
        (new ContactMessage())->insertRow(['ticket_id' => (int) $tid, 'user_id' => $this->userId, 'body' => $body]);
        (new ContactTicket())->updateRow((int) $tid, ['updated_at' => date('Y-m-d H:i:s')]);
        ActivityLog::logAdmin('contact_ticket_reply', $this->userId, null, (int) $tid);
        $this->detail($tid);
    }

    /**
     * PUT /api/moderation/tickets/{tid}/status — body { status }
     */
    public function status(string $tid)
    {
        $this->requireStaff();
        $this->ticket($tid);
        $status = (string) ($this->getJsonBody()['status'] ?? '');
        if (!array_key_exists($status, ContactTicket::STATUSES)) {
            $this->error('Statut invalide.');
        }
        (new ContactTicket())->updateStatus((int) $tid, $status, $status === 'closed' ? $this->userId : null);
        ActivityLog::logAdmin('contact_ticket_status', $this->userId, null, (int) $tid, ['status' => $status]);
        $this->detail($tid);
    }

    /**
     * PUT /api/moderation/tickets/{tid}/triage — body { category, priority, assigned_to (id|null), tags: [id] }
     */
    public function triage(string $tid)
    {
        $this->requireStaff();
        $ticket = $this->ticket($tid);
        $body = $this->getJsonBody();
        $assignee = is_numeric($body['assigned_to'] ?? null) ? (int) $body['assigned_to'] : null;
        try {
            TicketTriage::apply($ticket, (string) ($body['category'] ?? ''), (string) ($body['priority'] ?? ''), $assignee,
                is_array($body['tags'] ?? null) ? array_map('intval', $body['tags']) : [], (int) $this->userId,
                (string) (User::find($this->userId)->username ?? ''));
        } catch (\DomainException $e) {
            $this->error($e->getMessage(), 422);
        }
        $this->detail($tid);
    }
}
