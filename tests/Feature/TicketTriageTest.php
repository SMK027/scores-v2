<?php

namespace Tests\Feature;

use App\Services\Jwt;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TicketTriageTest extends TestCase
{
    use RefreshDatabase;

    private function spaceAdmin(): array
    {
        $user = $this->createUser();
        $spaceId = DB::table('spaces')->insertGetId(['name' => 'Club', 'created_by' => $user->id]);
        DB::table('space_members')->insert(['space_id' => $spaceId, 'user_id' => $user->id, 'role' => 'admin']);

        return [$user, $spaceId];
    }

    private function ticket(int $spaceId, int $userId, array $overrides = []): int
    {
        return DB::table('contact_tickets')->insertGetId(array_merge([
            'space_id' => $spaceId, 'user_id' => $userId, 'category' => 'assistance', 'subject' => 'Aide', 'status' => 'open',
        ], $overrides));
    }

    public function test_legacy_categories_are_seeded(): void
    {
        $this->assertSame(
            ['assistance', 'competition_request', 'restriction_contest', 'member_report', 'bug_report'],
            DB::table('ticket_categories')->orderBy('position')->pluck('slug')->all(),
        );
    }

    public function test_new_ticket_gets_category_default_priority(): void
    {
        [$user, $spaceId] = $this->spaceAdmin();

        $this->actingAs($user)->post("/spaces/{$spaceId}/contact/create", [
            'category' => 'member_report', 'subject' => 'Triche', 'body' => 'Un joueur triche.',
        ])->assertRedirect();

        $this->assertSame('high', DB::table('contact_tickets')->value('priority'));
    }

    public function test_inactive_category_is_not_offered(): void
    {
        [$user, $spaceId] = $this->spaceAdmin();
        DB::table('ticket_categories')->where('slug', 'bug_report')->update(['is_active' => 0]);

        $this->actingAs($user)->get("/spaces/{$spaceId}/contact/create")->assertOk()->assertDontSee('value="bug_report"', false);
        $this->actingAs($user)->post("/spaces/{$spaceId}/contact/create", ['category' => 'bug_report', 'subject' => 'X', 'body' => 'Y']);
        $this->assertSame(0, DB::table('contact_tickets')->count());

        $categories = $this->withToken(Jwt::encode(['user_id' => $user->id]))->getJson('/api/ticket-categories')
            ->assertOk()->json('categories');
        $this->assertNotContains('bug_report', array_column($categories, 'slug'));
    }

    public function test_moderator_triages_ticket_and_assignee_is_notified(): void
    {
        [$user, $spaceId] = $this->spaceAdmin();
        $ticketId = $this->ticket($spaceId, $user->id);
        $moderator = $this->createUser(['global_role' => 'moderator']);
        $colleague = $this->createUser(['global_role' => 'admin']);
        $tag = DB::table('ticket_tags')->insertGetId(['name' => 'doublon', 'color' => '#ff0000']);

        $this->actingAs($moderator)->post("/admin/contact/{$ticketId}/triage", [
            'category' => 'bug_report', 'priority' => 'urgent', 'assigned_to' => (string) $colleague->id, 'tags' => [(string) $tag],
        ])->assertRedirect("/admin/contact/{$ticketId}");

        $ticket = DB::table('contact_tickets')->find($ticketId);
        $this->assertSame('bug_report', $ticket->category);
        $this->assertSame('urgent', $ticket->priority);
        $this->assertSame($colleague->id, (int) $ticket->assigned_to);
        $this->assertSame([$tag], DB::table('contact_ticket_tag')->where('ticket_id', $ticketId)->pluck('tag_id')->map('intval')->all());
        $this->assertDatabaseHas('notifications', ['user_id' => $colleague->id, 'type' => 'ticket.assigned']);
        $this->assertDatabaseHas('activity_logs', ['action' => 'contact_ticket_triage']);

        // « Me l'assigner » : pas de notification à soi-même.
        $this->actingAs($moderator)->post("/admin/contact/{$ticketId}/triage", [
            'category' => 'bug_report', 'priority' => 'urgent', 'assign_me' => '1',
        ]);
        $this->assertSame($moderator->id, (int) DB::table('contact_tickets')->where('id', $ticketId)->value('assigned_to'));
        $this->assertDatabaseMissing('notifications', ['user_id' => $moderator->id]);
        $this->assertSame(0, DB::table('contact_ticket_tag')->count());
    }

    public function test_triage_rejects_non_staff_assignee(): void
    {
        [$user, $spaceId] = $this->spaceAdmin();
        $ticketId = $this->ticket($spaceId, $user->id);
        $moderator = $this->createUser(['global_role' => 'moderator']);

        $this->actingAs($moderator)->post("/admin/contact/{$ticketId}/triage", [
            'category' => 'assistance', 'priority' => 'normal', 'assigned_to' => (string) $user->id,
        ]);

        $this->assertNull(DB::table('contact_tickets')->where('id', $ticketId)->value('assigned_to'));
    }

    public function test_admin_list_filters_and_sorts_by_priority(): void
    {
        [$user, $spaceId] = $this->spaceAdmin();
        $moderator = $this->createUser(['global_role' => 'moderator']);
        $this->ticket($spaceId, $user->id, ['subject' => 'Sujet bas', 'priority' => 'low']);
        $this->ticket($spaceId, $user->id, ['subject' => 'Sujet urgent', 'priority' => 'urgent', 'assigned_to' => $moderator->id]);
        $this->ticket($spaceId, $user->id, ['subject' => 'Sujet fermé', 'priority' => 'urgent', 'status' => 'closed']);

        $this->actingAs($moderator)->get('/admin/contact')->assertOk()
            ->assertSeeInOrder(['Sujet urgent', 'Sujet bas', 'Sujet fermé']);

        $this->actingAs($moderator)->get('/admin/contact?assignee=me')->assertOk()
            ->assertSee('Sujet urgent')->assertDontSee('Sujet bas');
        $this->actingAs($moderator)->get('/admin/contact?priority=low')->assertOk()
            ->assertSee('Sujet bas')->assertDontSee('Sujet urgent');
    }

    public function test_space_api_hides_internal_triage_fields(): void
    {
        [$user, $spaceId] = $this->spaceAdmin();
        $ticketId = $this->ticket($spaceId, $user->id, ['priority' => 'urgent']);

        $json = $this->withToken(Jwt::encode(['user_id' => $user->id]))->getJson("/api/spaces/{$spaceId}/tickets/{$ticketId}")
            ->assertOk()->json('ticket');

        $this->assertSame('Demande d\'assistance', $json['category_label']);
        $this->assertArrayNotHasKey('priority', $json);
        $this->assertArrayNotHasKey('assigned_to', $json);
    }

    public function test_admin_manages_categories_and_tags(): void
    {
        $admin = $this->createUser(['global_role' => 'admin']);

        $this->actingAs($admin)->post('/admin/ticket-settings/categories/create', [
            'label' => 'Question de facturation', 'color' => '#123456', 'default_priority' => 'low',
        ])->assertRedirect('/admin/ticket-settings');
        $this->assertDatabaseHas('ticket_categories', ['slug' => 'question_de_facturation', 'default_priority' => 'low', 'color' => '#123456']);

        // Catégorie utilisée : suppression refusée.
        [$user, $spaceId] = $this->spaceAdmin();
        $this->ticket($spaceId, $user->id);
        $assistance = DB::table('ticket_categories')->where('slug', 'assistance')->value('id');
        $this->actingAs($admin)->post("/admin/ticket-settings/categories/{$assistance}/delete");
        $this->assertDatabaseHas('ticket_categories', ['slug' => 'assistance']);

        $new = DB::table('ticket_categories')->where('slug', 'question_de_facturation')->value('id');
        $this->actingAs($admin)->post("/admin/ticket-settings/categories/{$new}/delete");
        $this->assertDatabaseMissing('ticket_categories', ['slug' => 'question_de_facturation']);

        $this->actingAs($admin)->post('/admin/ticket-settings/tags/create', ['name' => 'en attente', 'color' => '#00ff00']);
        $tagId = DB::table('ticket_tags')->where('name', 'en attente')->value('id');
        $this->assertNotNull($tagId);
        $this->actingAs($admin)->post("/admin/ticket-settings/tags/{$tagId}/delete");
        $this->assertSame(0, DB::table('ticket_tags')->count());

        $this->actingAs($admin)->get('/admin/ticket-settings')->assertOk()->assertSee('Signalement de bug');
    }

    public function test_moderator_cannot_configure_categories(): void
    {
        $moderator = $this->createUser(['global_role' => 'moderator']);

        $this->actingAs($moderator)->get('/admin/ticket-settings')->assertRedirect('/');
        $this->actingAs($moderator)->post('/admin/ticket-settings/tags/create', ['name' => 'x'])->assertRedirect('/');
        $this->assertSame(0, DB::table('ticket_tags')->count());
    }
}
