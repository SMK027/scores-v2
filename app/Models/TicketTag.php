<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Support\Facades\DB;

/**
 * Modèle TicketTag — étiquettes posées par la modération sur les tickets de contact
 * (plusieurs par ticket, table pivot contact_ticket_tag). Usage interne : jamais montrées aux espaces.
 */
class TicketTag extends Model
{
    protected $table = 'ticket_tags';

    /**
     * Étiquettes avec leur nombre d'utilisations.
     *
     * @return list<array<string, mixed>>
     */
    public function findAllWithUsage(): array
    {
        return static::rows($this->q('tt')
            ->select('tt.*')
            ->selectSub(DB::table('contact_ticket_tag')->selectRaw('COUNT(*)')->whereColumn('tag_id', 'tt.id'), 'usage_count')
            ->orderBy('tt.name'));
    }

    /**
     * @return list<array<string, mixed>>
     */
    public function findAllOrdered(): array
    {
        return static::rows($this->q()->orderBy('name'));
    }

    /**
     * Étiquettes de plusieurs tickets : ticket_id => liste d'étiquettes.
     *
     * @param list<int> $ticketIds
     * @return array<int, list<array<string, mixed>>>
     */
    public static function forTickets(array $ticketIds): array
    {
        if ($ticketIds === []) {
            return [];
        }

        $rows = DB::table('contact_ticket_tag as ctt')
            ->join('ticket_tags as tt', 'tt.id', '=', 'ctt.tag_id')
            ->whereIn('ctt.ticket_id', $ticketIds)
            ->orderBy('tt.name')
            ->select('ctt.ticket_id', 'tt.id', 'tt.name', 'tt.color')
            ->get();

        $byTicket = [];
        foreach ($rows as $row) {
            $byTicket[(int) $row->ticket_id][] = ['id' => (int) $row->id, 'name' => $row->name, 'color' => $row->color];
        }

        return $byTicket;
    }

    /**
     * Remplace les étiquettes d'un ticket.
     *
     * @param list<int> $tagIds
     */
    public static function syncTicket(int $ticketId, array $tagIds): void
    {
        DB::transaction(function () use ($ticketId, $tagIds): void {
            DB::table('contact_ticket_tag')->where('ticket_id', $ticketId)->delete();
            if ($tagIds !== []) {
                DB::table('contact_ticket_tag')->insert(array_map(
                    static fn (int $tagId): array => ['ticket_id' => $ticketId, 'tag_id' => $tagId],
                    array_values(array_unique($tagIds)),
                ));
            }
        });
    }
}
