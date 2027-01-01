<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\ContactTicket;
use App\Models\Notification;
use App\Models\TicketCategory;
use App\Models\TicketTag;
use App\Models\User;

/**
 * Tri d'un ticket de contact par le staff (catégorie, priorité, responsable, étiquettes),
 * partagé par l'administration web et l'API mobile.
 */
class TicketTriage
{
    /**
     * Membres du staff global pouvant être responsables d'un ticket : id => nom.
     *
     * @return array<int, string>
     */
    public static function staffMembers(): array
    {
        return array_map('strval', User::query()
            ->whereIn('global_role', ['superadmin', 'admin', 'moderator'])
            ->where('is_anonymized', 0)
            ->orderBy('username')
            ->pluck('username', 'id')
            ->all());
    }

    /**
     * Applique le tri ; renvoie les changements (vide : aucune modification).
     *
     * @param array<string, mixed> $ticket ticket tel que ContactTicket::findWithDetails le renvoie
     * @param list<int> $tagIds
     * @return array<string, mixed>
     *
     * @throws \DomainException valeur refusée (message affichable)
     */
    public static function apply(array $ticket, string $category, string $priority, ?int $assignee, array $tagIds, int $actorId, string $actorName): array
    {
        if (!array_key_exists($category, TicketCategory::labels())) {
            throw new \DomainException('Catégorie invalide.');
        }
        if (!array_key_exists($priority, ContactTicket::PRIORITIES)) {
            throw new \DomainException('Priorité invalide.');
        }
        if ($assignee !== null && !array_key_exists($assignee, self::staffMembers())) {
            throw new \DomainException('Le responsable doit être un membre du staff.');
        }

        $ticketId = (int) $ticket['id'];
        $validTagIds = array_map('intval', array_column((new TicketTag())->findAllOrdered(), 'id'));
        $tagIds = array_values(array_intersect(array_map('intval', $tagIds), $validTagIds));

        $update = ['category' => $category, 'priority' => $priority];
        $previousAssignee = $ticket['assigned_to'] !== null ? (int) $ticket['assigned_to'] : null;
        if ($assignee !== $previousAssignee) {
            $update['assigned_to'] = $assignee;
            $update['assigned_at'] = $assignee !== null ? date('Y-m-d H:i:s') : null;
        }
        // Le tri ne compte pas comme une activité : updated_at reste celui du dernier message.
        $update['updated_at'] = $ticket['updated_at'];
        (new ContactTicket())->updateRow($ticketId, $update);

        $previousTagIds = array_column(TicketTag::forTickets([$ticketId])[$ticketId] ?? [], 'id');
        TicketTag::syncTicket($ticketId, $tagIds);

        $changes = [];
        foreach (['category', 'priority'] as $field) {
            if ($ticket[$field] !== $update[$field]) {
                $changes[$field] = [$ticket[$field], $update[$field]];
            }
        }
        if (array_key_exists('assigned_to', $update)) {
            $changes['assigned_to'] = [$previousAssignee, $assignee];
        }
        $previousTagIds = array_map('intval', $previousTagIds);
        sort($previousTagIds);
        $sortedTags = $tagIds;
        sort($sortedTags);
        if ($previousTagIds !== $sortedTags) {
            $changes['tags'] = $sortedTags;
        }

        if ($changes) {
            ActivityLog::logAdmin('contact_ticket_triage', $actorId, 'contact_ticket', $ticketId, $changes);
        }

        // Prévenir le nouveau responsable, sauf s'il s'est assigné lui-même.
        if (array_key_exists('assigned_to', $update) && $assignee !== null && $assignee !== $actorId) {
            (new Notification())->createForUser(
                $assignee,
                Notification::TYPE_TICKET_ASSIGNED,
                'Ticket assigné',
                $actorName . ' vous a assigné le ticket #' . $ticketId . ' : ' . $ticket['subject'],
                '/admin/contact/' . $ticketId,
            );
        }

        return $changes;
    }
}
