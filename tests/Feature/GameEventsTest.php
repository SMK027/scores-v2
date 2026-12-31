<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Game;
use App\Models\Round;
use App\Models\User;
use App\Services\Bracket;
use App\Services\GameEvents;
use App\Services\NotificationPreferences;
use App\Services\Notifier;
use App\Services\RoundService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Notifications de fin de partie et de tableau à élimination (dans l'appli et push).
 */
class GameEventsTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;
    private int $spaceId;
    private int $typeId;

    protected function setUp(): void
    {
        parent::setUp();
        $this->staff = $this->createUser(['global_role' => 'admin']);
        $this->spaceId = DB::table('spaces')->insertGetId(['name' => 'Club', 'created_by' => $this->staff->id]);
        DB::table('space_members')->insert(['space_id' => $this->spaceId, 'user_id' => $this->staff->id, 'role' => 'admin']);
        $this->typeId = DB::table('game_types')->insertGetId(['space_id' => $this->spaceId, 'name' => 'Belote', 'win_condition' => 'highest_score', 'min_players' => 2, 'max_players' => 2]);
    }

    private function player(string $name, ?User $user = null): int
    {
        return DB::table('players')->insertGetId(['space_id' => $this->spaceId, 'name' => $name, 'user_id' => $user?->id]);
    }

    /** @return list<object> */
    private function notificationsOf(User $user): array
    {
        return DB::table('notifications')->where('user_id', $user->id)->orderBy('id')->get()->all();
    }

    private function lastOf(User $user): object
    {
        $all = $this->notificationsOf($user);

        return $all[count($all) - 1];
    }

    public function test_game_end_notifies_linked_players_except_the_author(): void
    {
        $alice = $this->createUser();
        $bob = $this->createUser();
        DB::table('push_device_tokens')->insert(['user_id' => $bob->id, 'expo_push_token' => 'ExponentPushToken[bbbbbbbbbbbbbbbbbbbbbb]', 'platform' => 'ios']);
        NotificationPreferences::save($bob->id, ['game_completed' => ['in_app' => true, 'push' => true, 'email' => false]]);
        $pa = $this->player('Alice', $alice);
        $pb = $this->player('Bob', $bob);
        $ps = $this->player('Staff', $this->staff);
        $pc = $this->player('Invité');
        $gameId = DB::table('games')->insertGetId(['space_id' => $this->spaceId, 'game_type_id' => $this->typeId, 'status' => 'in_progress', 'created_by' => $this->staff->id, 'started_at' => now()]);
        foreach ([$pa, $pb, $ps, $pc] as $pid) {
            DB::table('game_players')->insert(['game_id' => $gameId, 'player_id' => $pid]);
        }

        $this->actingAs($this->staff);
        $service = new RoundService();
        $game = (new Game())->findWithDetails($gameId);
        $roundId = $service->create($game);
        $service->saveScores($game, (new Round())->findRow($roundId), [$pa => 30, $pb => 12, $ps => 5, $pc => 1]);
        $service->completeGame((new Game())->findWithDetails($gameId));
        GameEvents::flush();

        $this->assertSame('Victoire ! — 30 pt(s).', $this->notificationsOf($alice)[0]->message);
        $this->assertSame('🎲 Belote terminée', $this->notificationsOf($alice)[0]->title);
        $this->assertSame('Vous terminez 2e sur 4 — 12 pt(s). Vainqueur : Alice.', $this->notificationsOf($bob)[0]->message);
        $this->assertSame([], $this->notificationsOf($this->staff), 'L\'auteur de la fin de partie n\'est pas notifié.');

        $push = Notifier::pending()['push'];
        $this->assertCount(1, $push, 'Push seulement pour Bob, qui l\'a demandé.');
        $this->assertSame(['space_id' => $this->spaceId, 'game_id' => $gameId, 'type' => 'game.completed', 'url' => "/spaces/{$this->spaceId}/games/{$gameId}"], $push[0]['data']);
    }

    public function test_bracket_notifies_ready_matches_and_results(): void
    {
        $competitionId = DB::table('competitions')->insertGetId([
            'space_id' => $this->spaceId, 'name' => 'Coupe', 'status' => 'active', 'created_by' => $this->staff->id,
            'starts_at' => now()->subDay(), 'ends_at' => now()->addDay(),
        ]);
        DB::table('competition_game_types')->insert(['competition_id' => $competitionId, 'game_type_id' => $this->typeId]);
        $users = [];
        foreach (['A', 'B', 'C', 'D'] as $i => $name) {
            $users[$name] = $this->createUser();
            $pid = $this->player($name, $users[$name]);
            DB::table('competition_players')->insert(['competition_id' => $competitionId, 'player_id' => $pid]);
            DB::table('player_day_stats')->insert(['space_id' => $this->spaceId, 'day' => '2026-01-01', 'player_id' => $pid, 'played' => 10, 'won' => 9 - $i]);
        }

        Bracket::generate($competitionId, $this->spaceId, $this->typeId, false, $this->staff->id);
        $this->assertSame('Votre prochain match vous oppose à D.', $this->notificationsOf($users['A'])[0]->message);
        $this->assertSame('🏆 Demi-finales — Coupe', $this->notificationsOf($users['A'])[0]->title);

        $semi1 = DB::table('bracket_matches')->where(['competition_id' => $competitionId, 'round' => 1, 'position' => 0])->first();
        $semi2 = DB::table('bracket_matches')->where(['competition_id' => $competitionId, 'round' => 1, 'position' => 1])->first();
        Bracket::setWinner($competitionId, (int) $semi1->id, (int) $semi1->player1_id);
        $this->assertStringContainsString('qualifié(e) : Finale', $this->lastOf($users['A'])->message);
        $this->assertStringContainsString('contre A', $this->lastOf($users['D'])->message);

        Bracket::setWinner($competitionId, (int) $semi2->id, (int) $semi2->player2_id);
        $last = $this->lastOf($users['A']);
        $this->assertSame('Votre prochain match vous oppose à C.', $last->message, 'Finale complète : match prêt.');
        $this->assertStringEndsWith('/bracket#match-' . DB::table('bracket_matches')->where(['competition_id' => $competitionId, 'round' => 2])->value('id'), $last->url);
    }
}
