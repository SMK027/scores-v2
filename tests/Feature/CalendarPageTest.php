<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Page « Mon calendrier » : FullCalendar est compilé par Vite (plus de script CDN)
 * et l'adresse des événements reprend les filtres de la page.
 */
class CalendarPageTest extends TestCase
{
    use RefreshDatabase;

    public function test_calendar_container_carries_events_url_with_filters(): void
    {
        $user = $this->createUser();
        $spaceId = DB::table('spaces')->insertGetId(['name' => 'Club', 'created_by' => $user->id]);
        DB::table('space_members')->insert(['space_id' => $spaceId, 'user_id' => $user->id, 'role' => 'admin']);

        $this->actingAs($user)->get("/profile/calendar?space_id={$spaceId}&status=completed")->assertOk()
            ->assertSee("id=\"fc-calendar\" data-events-url=\"/profile/calendar/events?space_id={$spaceId}&amp;status=completed\"", false)
            ->assertDontSee('fullcalendar@', false)
            ->assertDontSee('$fcVersion', false);
    }

    public function test_calendar_events_url_without_filters(): void
    {
        $user = $this->createUser();

        $this->actingAs($user)->get('/profile/calendar')->assertOk()
            ->assertSee('data-events-url="/profile/calendar/events"', false);
    }
}
