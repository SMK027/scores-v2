<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Models\ContactTicket;
use App\Models\ActivityLog;

/**
 * Administration — Tickets de contact des espaces.
 */
class ContactController extends AdminController
{
    /**
     * Liste des tickets de contact (admin).
     */
    public function contactTickets()
    {
        $this->checkAdmin();

        $status   = trim((string) ($this->request()->query()['status'] ?? ''));
        $category = trim((string) ($this->request()->query()['category'] ?? ''));

        $ticketModel = new \App\Models\ContactTicket();
        $page = max(1, (int) ($this->request()->query()['page'] ?? 1));
        $result = $ticketModel->findAll($status, $category, $page);

        return $this->render('admin/contact_tickets', [
            'title'      => 'Tickets de contact',
            'activeMenu' => 'admin',
            'tickets'    => $result['data'],
            'pagination' => $result,
            'categories' => \App\Models\ContactTicket::CATEGORIES,
            'statuses'   => \App\Models\ContactTicket::STATUSES,
            'filterStatus'   => $status,
            'filterCategory' => $category,
        ]);
    }

    /**
     * Affiche un ticket de contact (admin).
     */
    public function contactTicketShow(string $ticketId)
    {
        $this->checkAdmin();

        $ticketModel  = new \App\Models\ContactTicket();
        $messageModel = new \App\Models\ContactMessage();

        $ticket = $ticketModel->findWithDetails((int) $ticketId);
        if (!$ticket) {
            $this->setFlash('danger', 'Ticket introuvable.');
            $this->redirect('/admin/contact');
            return;
        }

        $messages = $messageModel->findByTicket((int) $ticketId);

        return $this->render('admin/contact_ticket_show', [
            'title'      => 'Ticket #' . $ticketId,
            'activeMenu' => 'admin',
            'ticket'     => $ticket,
            'messages'   => $messages,
            'statuses'   => \App\Models\ContactTicket::STATUSES,
            'categories' => \App\Models\ContactTicket::CATEGORIES,
        ]);
    }

    /**
     * Répondre à un ticket (admin).
     */
    public function contactTicketReply(string $ticketId)
    {
        $this->checkAdmin();

        $ticketModel  = new \App\Models\ContactTicket();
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

        $ticketModel = new \App\Models\ContactTicket();
        $ticket = $ticketModel->findWithDetails((int) $ticketId);
        if (!$ticket) {
            $this->setFlash('danger', 'Ticket introuvable.');
            $this->redirect('/admin/contact');
            return;
        }

        $newStatus = $this->getPostData(['status'])['status'];
        if (!array_key_exists($newStatus, \App\Models\ContactTicket::STATUSES)) {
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
