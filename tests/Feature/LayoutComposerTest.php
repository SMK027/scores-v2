<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Space;
use App\Models\SpaceInvitation;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Données du layout principal (badge d'invitations, bandeaux de restriction).
 */
class LayoutComposerTest extends TestCase
{
    use RefreshDatabase;

    public function test_pending_invitation_badge_is_cached_and_refreshed_on_change(): void
    {
        $owner = $this->makeUser('owner');
        $guest = $this->makeUser('guest');
        $spaceId = $this->makeSpace($owner->id);

        $model = new SpaceInvitation();
        $invitationId = $model->invite($spaceId, $guest->id, $owner->id);

        $this->actingAs($guest)->get('/leaderboard')->assertOk()
            ->assertSee('vertical-align:middle;">1</span>', false);

        // Le compteur est servi par le cache : plus de requête sur space_invitations.
        DB::enableQueryLog();
        $this->actingAs($guest)->get('/leaderboard')->assertOk();
        $queries = array_filter(DB::getQueryLog(), fn ($q) => str_contains($q['query'], 'space_invitations'));
        $this->assertSame([], array_values($queries));

        $model->decline($invitationId);
        $this->assertFalse(Cache::has('layout:pending-invitations:' . $guest->id));
        $this->actingAs($guest)->get('/leaderboard')->assertOk()
            ->assertDontSee('vertical-align:middle;">1</span>', false);
    }

    public function test_user_and_space_restriction_banners(): void
    {
        $owner = $this->makeUser('owner2');
        $spaceId = $this->makeSpace($owner->id);
        (new User())->setRestrictions($owner->id, ['comments_manage' => true], 'Spam', $owner->id);
        (new Space())->updateRow($spaceId, ['restrictions' => json_encode(['contact' => true]), 'restriction_reason' => 'Contrôle']);

        $this->actingAs(User::find($owner->id))->get("/spaces/{$spaceId}")->assertOk()
            ->assertSee('Motif : Spam')
            ->assertSee('temporairement restreintes')
            ->assertSee('Motif : Contrôle');
    }

    private function makeUser(string $name): User
    {
        return $this->createUser(['username' => $name]);
    }

    private function makeSpace(int $ownerId): int
    {
        $id = DB::table('spaces')->insertGetId(['name' => 'Espace', 'created_by' => $ownerId]);
        DB::table('space_members')->insert(['space_id' => $id, 'user_id' => $ownerId, 'role' => 'admin']);

        return $id;
    }
}
