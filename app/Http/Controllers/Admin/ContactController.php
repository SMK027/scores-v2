<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Models\ActivityLog;
use App\Models\ContactTicket;
use App\Models\Notification;
use App\Models\TicketCategory;
use App\Models\TicketTag;
use App\Models\User;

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

        if (!array_key_exists($data['category'], TicketCategory::labels())) {
            $this->setFlash('danger', 'Catégorie invalide.');
            $this->redirect($back);
        }
        if (!array_key_exists($data['priority'], ContactTicket::PRIORITIES)) {
            $this->setFlash('danger', 'Priorité invalide.');
            $this->redirect($back);
        }

        $currentUserId = (int) $this->getCurrentUserId();
        $assignee = match (true) {
            isset($post['assign_me'])   => $currentUserId,
            $data['assigned_to'] === '' => null,
            default                     => (int) $data['assigned_to'],
        };
        if ($assignee !== null && !array_key_exists($assignee, $this->staffMembers())) {
            $this->setFlash('danger', 'Le responsable doit être un membre du staff.');
            $this->redirect($back);
        }

        $validTagIds = array_map('intval', array_column((new TicketTag())->findAllOrdered(), 'id'));
        $tagIds = array_values(array_intersect(
            array_map('intval', is_array($post['tags'] ?? null) ? $post['tags'] : []),
            $validTagIds,
        ));

        $update = ['category' => $data['category'], 'priority' => $data['priority']];
        $previousAssignee = $ticket['assigned_to'] !== null ? (int) $ticket['assigned_to'] : null;
        if ($assignee !== $previousAssignee) {
            $update['assigned_to'] = $assignee;
            $update['assigned_at'] = $assignee !== null ? date('Y-m-d H:i:s') : null;
        }
        // Le tri ne compte pas comme une activité : updated_at reste celui du dernier message.
        $update['updated_at'] = $ticket['updated_at'];
        $ticketModel->updateRow((int) $ticketId, $update);

        $previousTagIds = array_column(TicketTag::forTickets([(int) $ticketId])[(int) $ticketId] ?? [], 'id');
        TicketTag::syncTicket((int) $ticketId, $tagIds);

        $changes = [];
        foreach (['category', 'priority'] as $field) {
            if ($ticket[$field] !== $update[$field]) {
                $changes[$field] = [$ticket[$field], $update[$field]];
            }
        }
        if (array_key_exists('assigned_to', $update)) {
            $changes['assigned_to'] = [$previousAssignee, $assignee];
        }
        sort($previousTagIds);
        $sortedTags = $tagIds;
        sort($sortedTags);
        if ($previousTagIds !== $sortedTags) {
            $changes['tags'] = $sortedTags;
        }

        if ($changes) {
            ActivityLog::logAdmin('contact_ticket_triage', $currentUserId, 'contact_ticket', (int) $ticketId, $changes);
        }

        // Prévenir le nouveau responsable, sauf s'il s'est assigné lui-même.
        if (array_key_exists('assigned_to', $update) && $assignee !== null && $assignee !== $currentUserId) {
            (new Notification())->createForUser(
                $assignee,
                Notification::TYPE_TICKET_ASSIGNED,
                'Ticket assigné',
                current_username() . ' vous a assigné le ticket #' . (int) $ticketId . ' : ' . $ticket['subject'],
                $back,
            );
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
        return array_map('strval', User::query()
            ->whereIn('global_role', ['superadmin', 'admin', 'moderator'])
            ->where('is_anonymized', 0)
            ->orderBy('username')
            ->pluck('username', 'id')
            ->all());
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
