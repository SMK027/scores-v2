<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Un gestionnaire ne peut modifier ou supprimer que les types de jeu de son propre espace.
 */
class GameTypeOwnershipTest extends TestCase
{
    use RefreshDatabase;

    public function test_manager_cannot_touch_game_type_of_another_space(): void
    {
        $owner = $this->createUser(['username' => 'proprio']);
        $intruder = $this->createUser(['username' => 'intrus']);

        $victimSpace = DB::table('spaces')->insertGetId(['name' => 'Victime', 'created_by' => $owner->id]);
        $ownSpace = DB::table('spaces')->insertGetId(['name' => 'Perso', 'created_by' => $intruder->id]);
        DB::table('space_members')->insert([
            ['space_id' => $victimSpace, 'user_id' => $owner->id, 'role' => 'admin'],
            ['space_id' => $ownSpace, 'user_id' => $intruder->id, 'role' => 'admin'],
        ]);

        $typeId = DB::table('game_types')->insertGetId(['space_id' => $victimSpace, 'name' => 'Tarot', 'win_condition' => 'lowest_score']);
        DB::table('games')->insert(['space_id' => $victimSpace, 'game_type_id' => $typeId, 'status' => 'completed', 'created_by' => $owner->id]);

        $this->actingAs($intruder)
            ->post("/spaces/{$ownSpace}/game-types/{$typeId}/edit", ['name' => 'Piraté'])
            ->assertRedirect("/spaces/{$ownSpace}/game-types");
        $this->actingAs($intruder)
            ->post("/spaces/{$ownSpace}/game-types/{$typeId}/delete")
            ->assertRedirect("/spaces/{$ownSpace}/game-types");

        $this->assertSame('Tarot', DB::table('game_types')->where('id', $typeId)->value('name'));
        $this->assertSame(1, DB::table('games')->where('space_id', $victimSpace)->count());
    }
}
