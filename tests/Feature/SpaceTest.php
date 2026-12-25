<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SpaceTest extends TestCase
{
    use RefreshDatabase;

    private function createSpaceAs(User $user, string $name = 'Soirée jeux'): int
    {
        $this->actingAs($user)->post('/spaces/create', ['name' => $name, 'description' => ''])->assertRedirect();

        return (int) DB::table('spaces')->where('name', $name)->value('id');
    }

    public function test_user_can_create_space_and_becomes_admin(): void
    {
        $user = $this->createUser();
        $spaceId = $this->createSpaceAs($user);

        $this->assertSame('admin', DB::table('space_members')->where(['space_id' => $spaceId, 'user_id' => $user->id])->value('role'));
        $this->get("/spaces/{$spaceId}")->assertOk()->assertSee('Soirée jeux');
    }

    public function test_non_member_cannot_access_space(): void
    {
        $spaceId = $this->createSpaceAs($this->createUser());

        $this->actingAs($this->createUser())->get("/spaces/{$spaceId}")->assertRedirect('/spaces');
    }

    public function test_superadmin_can_access_any_space(): void
    {
        $spaceId = $this->createSpaceAs($this->createUser());

        $this->actingAs($this->createUser(['global_role' => 'superadmin']))->get("/spaces/{$spaceId}")->assertOk();
    }

    public function test_game_with_rounds_and_scores(): void
    {
        $spaceId = $this->createSpaceAs($this->createUser());

        $this->post("/spaces/{$spaceId}/players/create", ['name' => 'Alice', 'user_id' => ''])->assertRedirect();
        $this->post("/spaces/{$spaceId}/players/create", ['name' => 'Bob', 'user_id' => ''])->assertRedirect();
        $this->post("/spaces/{$spaceId}/game-types/create", [
            'name' => 'Tarot', 'description' => '', 'win_condition' => 'highest_score', 'min_players' => '2', 'max_players' => '5',
        ])->assertRedirect();

        $playerIds = DB::table('players')->where('space_id', $spaceId)->orderBy('id')->pluck('id')->all();
        $gameTypeId = DB::table('game_types')->where('space_id', $spaceId)->value('id');

        $this->post("/spaces/{$spaceId}/games/create", ['game_type_id' => $gameTypeId, 'notes' => '', 'player_ids' => $playerIds])->assertRedirect();
        $gameId = (int) DB::table('games')->where('space_id', $spaceId)->value('id');

        $this->post("/spaces/{$spaceId}/games/{$gameId}/status", ['status' => 'in_progress'])->assertRedirect();
        $this->post("/spaces/{$spaceId}/games/{$gameId}/rounds/create", ['notes' => ''])->assertRedirect();
        $roundId = (int) DB::table('rounds')->where('game_id', $gameId)->value('id');

        $this->post("/spaces/{$spaceId}/games/{$gameId}/rounds/{$roundId}/scores", [
            'scores' => [$playerIds[0] => '12', $playerIds[1] => '7'],
        ])->assertRedirect();

        $this->assertEquals(12, DB::table('round_scores')->where(['round_id' => $roundId, 'player_id' => $playerIds[0]])->value('score'));
        $this->get("/spaces/{$spaceId}/games/{$gameId}")->assertOk()->assertSee('Alice');
        $this->get("/spaces/{$spaceId}/stats")->assertOk();
    }
}
