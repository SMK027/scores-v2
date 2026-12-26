<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\Notification;

/**
 * Contrôleur des notifications in-app.
 */
class NotificationController extends Controller
{
    private Notification $notifModel;

    public function __construct()
    {
        $this->notifModel = new Notification();
    }

    /**
     * Endpoint de polling léger.
     * GET /notifications/poll
     *
     * Retourne:
     *   { unread_count: int, notifications: [...], max_id: int }
     *
     * Si ?since=ID est fourni, retourne aussi les nouvelles notifs depuis cet ID.
     */
    public function poll()
    {
        $this->requireAuth();
        $userId = (int) $this->getCurrentUserId();

        $unreadCount   = $this->notifModel->countUnread($userId);
        $notifications = $this->notifModel->getRecentForUser($userId, 15);

        // Curseur = plus grand id de l'utilisateur, et non celui des 15 plus récentes par date :
        // sinon toute notification d'id supérieur mais plus ancienne revenait comme « nouvelle ».
        $maxId = $this->notifModel->maxIdForUser($userId);

        // Nouvelles notifications depuis un ID connu (pour toasts JS)
        $sinceId = max(0, (int) ($this->request()->query()['since'] ?? 0));
        $newItems = $sinceId > 0
            ? $this->notifModel->getNewSince($userId, $sinceId)
            : [];

        $this->json([
            'unread_count'  => $unreadCount,
            'notifications' => $notifications,
            'new_items'     => $newItems,
            'max_id'        => $maxId,
        ]);
    }

    /**
     * Marque une notification comme lue.
     * POST /notifications/{id}/read
     */
    public function markRead(string $id)
    {
        $this->requireAuth();


        $this->notifModel->markAsRead((int) $id, (int) $this->getCurrentUserId());
        $this->json(['success' => true]);
    }

    /**
     * Marque toutes les notifications comme lues.
     * POST /notifications/read-all
     */
    public function markAllRead()
    {
        $this->requireAuth();


        $this->notifModel->markAllAsRead((int) $this->getCurrentUserId());
        $this->json(['success' => true]);
    }
}
