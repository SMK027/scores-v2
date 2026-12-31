<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use App\Services\Bracket;
use App\Services\RoundService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Tableau à élimination directe : têtes de série, exemptions, qualification automatique,
 * petite finale, corrections et droits.
 */
class BracketTest extends TestCase
{
    use RefreshDatabase;

    private User $staff;
    private int $spaceId;
    private int $competitionId;
    private int $typeId;
    /** @var array<string, int> */
    private array $players = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->staff = $this->createUser(['global_role' => 'admin']);
        $this->spaceId = DB::table('spaces')->insertGetId(['name' => 'Club', 'created_by' => $this->staff->id]);
        DB::table('space_members')->insert(['space_id' => $this->spaceId, 'user_id' => $this->staff->id, 'role' => 'admin']);
        $this->competitionId = DB::table('competitions')->insertGetId([
            'space_id' => $this->spaceId, 'name' => 'Coupe', 'status' => 'active', 'created_by' => $this->staff->id,
            'starts_at' => now()->subDay(), 'ends_at' => now()->addDay(),
        ]);
        $this->typeId = DB::table('game_types')->insertGetId(['space_id' => $this->spaceId, 'name' => 'Duel', 'win_condition' => 'highest_score', 'min_players' => 2, 'max_players' => 2]);
        DB::table('competition_game_types')->insert(['competition_id' => $this->competitionId, 'game_type_id' => $this->typeId]);
    }

    /** Inscrit des joueurs ; $wins = manches gagnées dans l'espace (classement des têtes de série). */
    private function register(array $wins): void
    {
        foreach ($wins as $name => $won) {
            $id = DB::table('players')->insertGetId(['space_id' => $this->spaceId, 'name' => $name]);
            $this->players[$name] = $id;
            DB::table('competition_players')->insert(['competition_id' => $this->competitionId, 'player_id' => $id]);
            if ($won !== null) {
                DB::table('player_day_stats')->insert(['space_id' => $this->spaceId, 'day' => '2026-01-01', 'player_id' => $id, 'played' => 10, 'won' => $won]);
            }
        }
    }

    private function generate(bool $thirdPlace = false): void
    {
        $this->actingAs($this->staff)->post("/spaces/{$this->spaceId}/competitions/{$this->competitionId}/bracket", [
            'game_type_id' => $this->typeId, 'third_place' => $thirdPlace ? '1' : '',
        ])->assertRedirect();
    }

    private function match(int $round, int $position): object
    {
        return DB::table('bracket_matches')->where(['competition_id' => $this->competitionId, 'round' => $round, 'position' => $position])->first();
    }

    /** Joue la partie d'un match : $winner marque plus de points que son adversaire. */
    private function play(object $match, int $winner): void
    {
        $this->actingAs($this->staff)->post("/spaces/{$this->spaceId}/competitions/{$this->competitionId}/bracket/matches/{$match->id}/start")->assertRedirect();
        $gameId = (int) DB::table('bracket_matches')->where('id', $match->id)->value('game_id');
        $game = DB::table('games')->where('id', $gameId)->first();
        $this->assertSame($this->competitionId, (int) $game->competition_id);

        $loser = (int) $match->player1_id === $winner ? (int) $match->player2_id : (int) $match->player1_id;
        $this->finish($gameId, [$winner => 10, $loser => 3]);
    }

    /** Une manche avec ces scores, puis fin de partie (chemin de l'interface). */
    private function finish(int $gameId, array $scores): void
    {
        $service = new RoundService();
        $game = (new \App\Models\Game())->findWithDetails($gameId);
        $roundId = $service->create($game);
        $service->saveScores($game, (new \App\Models\Round())->findRow($roundId), $scores);
        $service->completeGame((new \App\Models\Game())->findWithDetails($gameId));
    }

    public function test_seed_order_is_the_classic_placement(): void
    {
        $this->assertSame([1, 4, 2, 3], Bracket::seedOrder(4));
        $this->assertSame([1, 8, 4, 5, 2, 7, 3, 6], Bracket::seedOrder(8));
        $this->assertSame('Quarts de finale', Bracket::roundName(1, 3));
        $this->assertSame('Huitièmes de finale', Bracket::roundName(1, 4));
        $this->assertSame('1/16 de finale', Bracket::roundName(1, 5));
    }

    public function test_seeding_follows_space_ranking_and_top_seeds_get_byes(): void
    {
        // 5 inscrits : tableau de 8, les têtes de série 1 à 3 sont exemptées.
        $this->register(['Eve' => null, 'Alice' => 9, 'Bob' => 7, 'Chloé' => 5, 'David' => 1]);
        $this->generate();

        $this->assertSame(8, (int) DB::table('competition_brackets')->where('competition_id', $this->competitionId)->value('size'));
        $this->assertSame(7, DB::table('bracket_matches')->where('competition_id', $this->competitionId)->count());

        // Position 0 : 1 (Alice) contre 8 (vide) → Alice qualifiée d'office en demi-finale.
        $first = $this->match(1, 0);
        $this->assertSame($this->players['Alice'], (int) $first->player1_id);
        $this->assertNull($first->player2_id);
        $this->assertSame('bye', $first->decided_by);
        $this->assertSame($this->players['Alice'], (int) $this->match(2, 0)->player1_id);

        // Position 1 : 4 (David) contre 5 (Eve, sans manche jouée, dernière tête de série).
        $second = $this->match(1, 1);
        $this->assertSame([$this->players['David'], $this->players['Eve']], [(int) $second->player1_id, (int) $second->player2_id]);
        $this->assertSame([4, 5], [(int) $second->seed1, (int) $second->seed2]);
        $this->assertNull($second->winner_id);

        // Bob (2) et Chloé (3) exemptés, opposés en demi-finale.
        $this->assertSame([$this->players['Bob'], $this->players['Chloé']], [(int) $this->match(2, 1)->player1_id, (int) $this->match(2, 1)->player2_id]);

        $this->actingAs($this->staff)->get("/spaces/{$this->spaceId}/competitions/{$this->competitionId}/bracket")
            ->assertOk()->assertSee('Quarts de finale')->assertSee('Exempt')->assertSee('Lancer la partie');
    }

    public function test_game_result_advances_winner_and_third_place_is_played(): void
    {
        $this->register(['A' => 9, 'B' => 8, 'C' => 7, 'D' => 6]);
        $this->generate(true);
        $this->assertSame(4, DB::table('bracket_matches')->where('competition_id', $this->competitionId)->count());

        $this->play($this->match(1, 0), $this->players['D']); // A (1) contre D (4) : surprise
        $this->play($this->match(1, 1), $this->players['B']); // B (2) contre C (3)

        $final = $this->match(2, 0);
        $this->assertSame([$this->players['D'], $this->players['B']], [(int) $final->player1_id, (int) $final->player2_id]);
        $this->assertSame([4, 2], [(int) $final->seed1, (int) $final->seed2]);
        $third = $this->match(2, 1);
        $this->assertSame(1, (int) $third->is_third_place);
        $this->assertSame([$this->players['A'], $this->players['C']], [(int) $third->player1_id, (int) $third->player2_id]);

        $this->play($final, $this->players['B']);
        $this->play($third, $this->players['A']);

        $view = Bracket::view($this->competitionId);
        $this->assertSame(['B', 'D', 'A'], array_column($view['podium'], 'name'));
        $this->assertSame('done', $view['rounds'][1]['matches'][0]['state']);
    }

    public function test_manual_winner_correction_and_locked_downstream(): void
    {
        $this->register(['A' => 9, 'B' => 8, 'C' => 7, 'D' => 6]);
        $this->generate();
        $base = "/spaces/{$this->spaceId}/competitions/{$this->competitionId}/bracket/matches";
        $semi = $this->match(1, 0);

        // Un membre de l'espace sans rôle global ne désigne pas de vainqueur.
        $member = $this->createUser();
        DB::table('space_members')->insert(['space_id' => $this->spaceId, 'user_id' => $member->id, 'role' => 'admin']);
        $this->actingAs($member)->post("{$base}/{$semi->id}/winner", ['player_id' => $this->players['A']]);
        $this->assertNull($this->match(1, 0)->winner_id);
        $this->actingAs($member)->get("/spaces/{$this->spaceId}/competitions/{$this->competitionId}/bracket")->assertOk()->assertDontSee('Lancer la partie');

        // Forfait : le personnel qualifie A, puis corrige en D.
        $this->actingAs($this->staff)->post("{$base}/{$semi->id}/winner", ['player_id' => $this->players['A']]);
        $this->assertSame($this->players['A'], (int) $this->match(2, 0)->player1_id);
        $this->actingAs($this->staff)->post("{$base}/{$semi->id}/winner", ['player_id' => $this->players['D']]);
        $this->assertSame($this->players['D'], (int) $this->match(2, 0)->player1_id);
        $this->assertSame('manual', $this->match(1, 0)->decided_by);

        // Un joueur étranger au match est refusé.
        $this->actingAs($this->staff)->post("{$base}/{$semi->id}/winner", ['player_id' => $this->players['B']])->assertSessionHas('flash');
        $this->assertSame($this->players['D'], (int) $this->match(1, 0)->winner_id);

        // Finale lancée : la demi-finale ne peut plus changer de vainqueur.
        $this->actingAs($this->staff)->post("{$base}/{$this->match(1, 1)->id}/winner", ['player_id' => $this->players['B']]);
        $this->actingAs($this->staff)->post("{$base}/{$this->match(2, 0)->id}/start");
        $this->assertNotNull($this->match(2, 0)->game_id);
        $this->actingAs($this->staff)->post("{$base}/{$semi->id}/winner", ['player_id' => $this->players['A']]);
        $this->assertSame($this->players['D'], (int) $this->match(2, 0)->player1_id);
        $this->actingAs($this->staff)->post("{$base}/{$semi->id}/winner", ['player_id' => 0]);
        $this->assertSame($this->players['D'], (int) $this->match(1, 0)->winner_id);
    }

    public function test_tie_leaves_match_open_and_rules_are_enforced(): void
    {
        $this->register(['A' => 9, 'B' => 8]);
        $this->actingAs($this->staff)->post("/spaces/{$this->spaceId}/competitions/{$this->competitionId}/bracket", ['game_type_id' => 999999]);
        $this->assertSame(0, DB::table('competition_brackets')->count(), 'Type de jeu non autorisé refusé.');

        $this->generate(true);
        $this->assertSame(0, (int) DB::table('competition_brackets')->value('third_place'), 'Pas de petite finale sous 4 joueurs.');
        $final = $this->match(1, 0);
        $this->actingAs($this->staff)->post("/spaces/{$this->spaceId}/competitions/{$this->competitionId}/bracket/matches/{$final->id}/start");
        $gameId = (int) DB::table('bracket_matches')->where('id', $final->id)->value('game_id');
        $this->finish($gameId, [$this->players['A'] => 5, $this->players['B'] => 5]);
        $this->assertNull($this->match(1, 0)->winner_id, 'Égalité : vainqueur à désigner.');

        // Suppression du tableau : la partie reste dans la compétition.
        $this->actingAs($this->staff)->post("/spaces/{$this->spaceId}/competitions/{$this->competitionId}/bracket/delete");
        $this->assertSame(0, DB::table('bracket_matches')->count());
        $this->assertSame($this->competitionId, (int) DB::table('games')->where('id', $gameId)->value('competition_id'));
    }
}
