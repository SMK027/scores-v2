<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class NotificationPollTest extends TestCase
{
    use RefreshDatabase;

    private function notify(int $userId, string $createdAt): int
    {
        return (int) DB::table('notifications')->insertGetId([
            'user_id' => $userId, 'type' => 'space.invite', 'title' => 'Invitation', 'message' => 'Rejoignez-nous',
            'is_read' => 0, 'created_at' => $createdAt,
        ]);
    }

    public function test_cursor_is_the_highest_id_even_if_it_is_not_the_most_recent(): void
    {
        $user = $this->createUser();
        $this->notify($user->id, '2026-12-01 10:00:00');
        $older = $this->notify($user->id, '2020-01-01 10:00:00'); // id le plus grand, date la plus ancienne

        $data = $this->actingAs($user)->getJson('/notifications/poll')->assertOk()->json();
        $this->assertSame($older, $data['max_id']);

        $again = $this->actingAs($user)->getJson('/notifications/poll?since=' . $data['max_id'])->json();
        $this->assertSame([], $again['new_items']);
    }

    public function test_new_items_are_capped(): void
    {
        $user = $this->createUser();
        $first = $this->notify($user->id, '2026-12-01 10:00:00');
        for ($i = 0; $i < 30; $i++) {
            $this->notify($user->id, '2026-12-02 10:00:00');
        }

        $data = $this->actingAs($user)->getJson('/notifications/poll?since=' . $first)->json();
        $this->assertCount(20, $data['new_items']);
        $this->assertSame(31, $data['unread_count']);
    }
}
