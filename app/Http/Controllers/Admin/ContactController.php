<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Models\ActivityLog;
use App\Models\ContactTicket;
use App\Models\TicketCategory;
use App\Models\TicketTag;
use App\Services\TicketTriage;

/**
 * Administration — Tickets de contact des espaces : réponses, statut et tri (catégorie, priorité,
 * responsable, étiquettes). Ouvert à tout le staff global, modérateurs compris.
 */
class ContactController extends AdminController
{
    /**
     * Liste des tickets de contact (admin), avec filtres de tri.
     */
    public function contactTickets()
    {
        $this->checkAdmin();

        $query = $this->request()->query();
        $filters = [];
        foreach (['status', 'category', 'priority', 'assignee', 'tag'] as $key) {
            $filters[$key] = is_scalar($query[$key] ?? null) ? trim((string) $query[$key]) : '';
        }

        $ticketModel = new ContactTicket();
        $page = max(1, (int) ($query['page'] ?? 1));
        $result = $ticketModel->findForAdmin($filters, $page, 50, $this->getCurrentUserId());

        return $this->render('admin/contact_tickets', [
            'title'      => 'Tickets de contact',
            'activeMenu' => 'admin',
            'tickets'    => $result['data'],
            'pagination' => $result,
            'categories' => TicketCategory::labels(),
            'statuses'   => ContactTicket::STATUSES,
            'priorities' => ContactTicket::PRIORITIES,
            'tags'       => (new TicketTag())->findAllOrdered(),
            'staff'      => $this->staffMembers(),
            'filters'    => $filters,
            'summary'    => $ticketModel->openSummary(),
            'canConfigure' => in_array(current_global_role(), ['superadmin', 'admin'], true),
        ]);
    }

    /**
     * Affiche un ticket de contact (admin).
     */
    public function contactTicketShow(string $ticketId)
    {
        $this->checkAdmin();

        $ticketModel  = new ContactTicket();
        $messageModel = new \App\Models\ContactMessage();

        $ticket = $ticketModel->findWithDetails((int) $ticketId);
        if (!$ticket) {
            $this->setFlash('danger', 'Ticket introuvable.');
            $this->redirect('/admin/contact');
            return;
        }

        $messages = $messageModel->findByTicket((int) $ticketId);
        $ticketTags = TicketTag::forTickets([(int) $ticketId])[(int) $ticketId] ?? [];

        return $this->render('admin/contact_ticket_show', [
            'title'      => 'Ticket #' . $ticketId,
            'activeMenu' => 'admin',
            'ticket'     => $ticket,
            'messages'   => $messages,
            'statuses'   => ContactTicket::STATUSES,
            'categories' => TicketCategory::labels(),
            'priorities' => ContactTicket::PRIORITIES,
            'tags'       => (new TicketTag())->findAllOrdered(),
            'ticketTagIds' => array_column($ticketTags, 'id'),
            'staff'      => $this->staffMembers(),
        ]);
    }

    /**
     * Tri d'un ticket : catégorie, priorité, responsable et étiquettes (modérateurs compris).
     */
    public function contactTicketTriage(string $ticketId)
    {
        $this->checkAdmin();

        $ticketModel = new ContactTicket();
        $ticket = $ticketModel->findWithDetails((int) $ticketId);
        if (!$ticket) {
            $this->setFlash('danger', 'Ticket introuvable.');
            $this->redirect('/admin/contact');
        }

        $post = $this->request()->post();
        $data = $this->getPostData(['category', 'priority', 'assigned_to']);
        $back = '/admin/contact/' . (int) $ticketId;

        $currentUserId = (int) $this->getCurrentUserId();
        $assignee = match (true) {
            isset($post['assign_me'])   => $currentUserId,
            $data['assigned_to'] === '' => null,
            default                     => (int) $data['assigned_to'],
        };

        try {
            $changes = TicketTriage::apply($ticket, $data['category'], $data['priority'], $assignee,
                is_array($post['tags'] ?? null) ? array_map('intval', $post['tags']) : [], $currentUserId, (string) current_username());
        } catch (\DomainException $e) {
            $this->setFlash('danger', $e->getMessage());
            $this->redirect($back);
        }

        $this->setFlash('success', $changes ? 'Ticket mis à jour.' : 'Aucune modification.');
        $this->redirect($back);
    }

    /**
     * Membres du staff global pouvant être responsables d'un ticket : id => nom.
     *
     * @return array<int, string>
     */
    private function staffMembers(): array
    {
        return TicketTriage::staffMembers();
    }

    /**
     * Répondre à un ticket (admin).
     */
    public function contactTicketReply(string $ticketId)
    {
        $this->checkAdmin();

        $ticketModel  = new ContactTicket();
        $messageModel = new \App\Models\ContactMessage();

        $ticket = $ticketModel->findWithDetails((int) $ticketId);
        if (!$ticket) {
            $this->setFlash('danger', 'Ticket introuvable.');
            $this->redirect('/admin/contact');
            return;
        }

        if ($ticket['status'] === 'closed') {
            $this->setFlash('danger', 'Ce ticket est fermé.');
            $this->redirect('/admin/contact/' . $ticketId);
            return;
        }

        $body = $this->getPostData(['body'])['body'];
        if ($body === '') {
            $this->setFlash('danger', 'Le message ne peut pas être vide.');
            $this->redirect('/admin/contact/' . $ticketId);
            return;
        }

        $messageModel->insertRow([
            'ticket_id' => (int) $ticketId,
            'user_id'   => $this->getCurrentUserId(),
            'body'      => $body,
        ]);

        $ticketModel->updateRow((int) $ticketId, [
            'updated_at' => date('Y-m-d H:i:s'),
        ]);

        ActivityLog::logAdmin('contact_ticket_reply', $this->getCurrentUserId(), null, (int) $ticketId);

        $this->setFlash('success', 'Réponse envoyée.');
        $this->redirect('/admin/contact/' . $ticketId);
    }

    /**
     * Mettre à jour le statut d'un ticket (admin).
     */
    public function contactTicketUpdateStatus(string $ticketId)
    {
        $this->checkAdmin();

        $ticketModel = new ContactTicket();
        $ticket = $ticketModel->findWithDetails((int) $ticketId);
        if (!$ticket) {
            $this->setFlash('danger', 'Ticket introuvable.');
            $this->redirect('/admin/contact');
            return;
        }

        $newStatus = $this->getPostData(['status'])['status'];
        if (!array_key_exists($newStatus, ContactTicket::STATUSES)) {
            $this->setFlash('danger', 'Statut invalide.');
            $this->redirect('/admin/contact/' . $ticketId);
            return;
        }

        $closedBy = ($newStatus === 'closed') ? $this->getCurrentUserId() : null;
        $ticketModel->updateStatus((int) $ticketId, $newStatus, $closedBy);

        ActivityLog::logAdmin('contact_ticket_status', $this->getCurrentUserId(), null, (int) $ticketId, [
            'status' => $newStatus,
        ]);

        $this->setFlash('success', 'Statut mis à jour.');
        $this->redirect('/admin/contact/' . $ticketId);
    }
}
