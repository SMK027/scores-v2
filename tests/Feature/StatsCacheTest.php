<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Services\StatsCache;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Cache des statistiques : réutilisation et invalidation par les écritures SQL.
 */
class StatsCacheTest extends TestCase
{
    use RefreshDatabase;

    public function test_detects_writes_on_watched_tables_only(): void
    {
        $this->assertTrue(StatsCache::writesWatchedTable('insert into `round_scores` (`round_id`) values (?)'));
        $this->assertTrue(StatsCache::writesWatchedTable('update `games` set `status` = ? where `id` = ?'));
        $this->assertTrue(StatsCache::writesWatchedTable('delete from `rounds` where `id` = ?'));
        $this->assertFalse(StatsCache::writesWatchedTable('select * from `games`'));
        $this->assertFalse(StatsCache::writesWatchedTable('update `users` set `last_login` = ?'));
        $this->assertFalse(StatsCache::writesWatchedTable('insert into `notifications` (`user_id`) values (?)'));
    }

    public function test_cached_value_is_reused_until_a_watched_write(): void
    {
        $calls = 0;
        $compute = function () use (&$calls) {
            return ++$calls;
        };

        $this->assertSame(1, StatsCache::remember('demo', $compute));
        $this->assertSame(1, StatsCache::remember('demo', $compute));

        DB::table('notifications')->insert(['user_id' => $this->createUser()->id, 'type' => 'info', 'title' => 't', 'message' => 'm']);
        $this->assertSame(1, StatsCache::remember('demo', $compute), 'table non surveillée');

        $user = $this->createUser();
        $spaceId = DB::table('spaces')->insertGetId(['name' => 'Club', 'created_by' => $user->id]);
        $this->assertSame(2, StatsCache::remember('demo', $compute));

        // Deux écritures de suite après une lecture : la première invalide, la seconde aussi
        // dès qu'une lecture s'est intercalée.
        DB::table('players')->insert(['space_id' => $spaceId, 'name' => 'A']);
        $this->assertSame(3, StatsCache::remember('demo', $compute));
        DB::table('players')->insert(['space_id' => $spaceId, 'name' => 'B']);
        $this->assertSame(4, StatsCache::remember('demo', $compute));
    }

    public function test_leaderboard_page_reflects_new_results(): void
    {
        $user = $this->createUser(['username' => 'champion']);
        DB::table('leaderboard_config')->updateOrInsert(['setting_key' => 'min_rounds_played'], ['setting_value' => '1']);
        DB::table('leaderboard_config')->updateOrInsert(['setting_key' => 'min_spaces_played'], ['setting_value' => '1']);

        $this->actingAs($user)->get('/leaderboard')->assertOk()->assertDontSee('href="/profile/champion"', false);

        $spaceId = DB::table('spaces')->insertGetId(['name' => 'Club', 'created_by' => $user->id]);
        DB::table('space_members')->insert(['space_id' => $spaceId, 'user_id' => $user->id, 'role' => 'admin']);
        $typeId = DB::table('game_types')->insertGetId(['space_id' => $spaceId, 'name' => 'Belote', 'win_condition' => 'highest_score']);
        $playerId = DB::table('players')->insertGetId(['space_id' => $spaceId, 'name' => 'Moi', 'user_id' => $user->id]);
        $gameId = DB::table('games')->insertGetId(['space_id' => $spaceId, 'game_type_id' => $typeId, 'status' => 'completed', 'created_by' => $user->id]);
        DB::table('game_players')->insert(['game_id' => $gameId, 'player_id' => $playerId]);
        $roundId = DB::table('rounds')->insertGetId(['game_id' => $gameId, 'round_number' => 1, 'status' => 'completed']);
        DB::table('round_scores')->insert(['round_id' => $roundId, 'player_id' => $playerId, 'score' => 10]);
        // Écritures SQL brutes : elles ne signalent rien aux agrégats (voir PlayerStatsTest).
        \App\Services\PlayerStats::rebuildSpace($spaceId);

        $this->actingAs($user)->get('/leaderboard')->assertOk()->assertSee('href="/profile/champion"', false);
    }
}
