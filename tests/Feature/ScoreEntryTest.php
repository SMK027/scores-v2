<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Saisie des scores dans un espace : « Enregistrer + manche suivante » et champs adaptés au mobile.
 */
class ScoreEntryTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private int $spaceId;
    private int $gameId;
    private int $alice;
    private int $bob;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = $this->createUser();
        $this->spaceId = DB::table('spaces')->insertGetId(['name' => 'Club', 'created_by' => $this->user->id]);
        DB::table('space_members')->insert(['space_id' => $this->spaceId, 'user_id' => $this->user->id, 'role' => 'admin']);
        $typeId = DB::table('game_types')->insertGetId(['space_id' => $this->spaceId, 'name' => 'Belote', 'win_condition' => 'highest_score']);
        $this->alice = DB::table('players')->insertGetId(['space_id' => $this->spaceId, 'name' => 'Alice']);
        $this->bob = DB::table('players')->insertGetId(['space_id' => $this->spaceId, 'name' => 'Bob']);
        $this->gameId = DB::table('games')->insertGetId(['space_id' => $this->spaceId, 'game_type_id' => $typeId, 'status' => 'in_progress', 'created_by' => $this->user->id]);
        DB::table('game_players')->insert([
            ['game_id' => $this->gameId, 'player_id' => $this->alice],
            ['game_id' => $this->gameId, 'player_id' => $this->bob],
        ]);
    }

    private function url(string $path = ''): string
    {
        return "/spaces/{$this->spaceId}/games/{$this->gameId}{$path}";
    }

    public function test_entry_form_is_mobile_friendly(): void
    {
        $this->actingAs($this->user)->post($this->url('/rounds/create'));
        $roundId = (int) DB::table('rounds')->where('game_id', $this->gameId)->value('id');

        $this->actingAs($this->user)->get($this->url())->assertOk()
            ->assertSee("id=\"round-{$roundId}\"", false)
            ->assertSee('inputmode="decimal" enterkeyhint="next" data-score-input', false)
            ->assertSee('class="btn btn-sm btn-outline score-negate"', false)
            ->assertSee('name="next_round" value="1"', false);
    }

    public function test_ajax_save_and_next_round(): void
    {
        $this->actingAs($this->user)->post($this->url('/rounds/create'));
        $roundId = (int) DB::table('rounds')->where('game_id', $this->gameId)->value('id');

        $response = $this->actingAs($this->user)->post($this->url("/rounds/{$roundId}/scores"),
            ['scores' => [$this->alice => 10, $this->bob => -4], 'next_round' => '1'],
            ['X-Requested-With' => 'XMLHttpRequest']);

        $nextId = (int) DB::table('rounds')->where('game_id', $this->gameId)->where('id', '!=', $roundId)->value('id');
        $response->assertOk()->assertJson(['success' => true, 'next_round_id' => $nextId]);
        $this->assertSame(-4.0, (float) DB::table('round_scores')->where(['round_id' => $roundId, 'player_id' => $this->bob])->value('score'));

        // Correction d'une manche terminée : pas de nouvelle manche, même avec next_round.
        $this->actingAs($this->user)->post($this->url("/rounds/{$nextId}/scores"), ['scores' => [$this->alice => 1, $this->bob => 2]]);
        $this->actingAs($this->user)->post($this->url("/rounds/{$roundId}/scores"), ['scores' => [$this->alice => 11, $this->bob => -4], 'next_round' => '1'])
            ->assertRedirect($this->url());
        $this->assertSame(2, DB::table('rounds')->where('game_id', $this->gameId)->count());
    }
}
