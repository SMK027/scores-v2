<?php

declare(strict_types=1);

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Repères d'accessibilité du layout (lien d'évitement, régions, page courante, messages).
 */
class AccessibilityTest extends TestCase
{
    use RefreshDatabase;

    public function test_layout_landmarks_and_current_page(): void
    {
        $user = $this->createUser();
        $spaceId = DB::table('spaces')->insertGetId(['name' => 'Club', 'created_by' => $user->id]);
        DB::table('space_members')->insert(['space_id' => $spaceId, 'user_id' => $user->id, 'role' => 'admin']);

        $this->actingAs($user)->get("/spaces/{$spaceId}/games")->assertOk()
            ->assertSee('<a href="#main-content" class="skip-link">Aller au contenu</a>', false)
            ->assertSee('id="main-content"', false)
            ->assertSee('aria-label="Navigation principale"', false)
            ->assertSee('aria-expanded="false" aria-controls="navbarMenu"', false)
            ->assertSeeInOrder(["/spaces/{$spaceId}/games\"", 'aria-current="page"'], false);
    }

    public function test_flash_messages_are_announced(): void
    {
        $this->withSession(['flash' => ['type' => 'danger', 'message' => 'Erreur']])->get('/login')
            ->assertSee('role="alert"', false)
            ->assertSee('aria-label="Fermer le message"', false);
        $this->withSession(['flash' => ['type' => 'success', 'message' => 'Bravo']])->get('/login')
            ->assertSee('role="status"', false);
    }

    public function test_meta_tags_for_sharing_and_indexing(): void
    {
        $this->get('/')->assertOk()
            ->assertSee('<meta name="description" content="Scores : enregistrez vos parties', false)
            ->assertSee('<meta property="og:title" content="Accueil - Scores">', false)
            ->assertSee('og-image.jpg', false)
            ->assertSee('<link rel="manifest" href="/site.webmanifest">', false)
            ->assertSee('<link rel="canonical"', false)
            ->assertDontSee('noindex', false);

        $user = $this->createUser();
        $this->actingAs($user)->get('/spaces')->assertOk()->assertSee('<meta name="robots" content="noindex, nofollow">', false);

        foreach (['/favicon.ico', '/icon.svg', '/icon-192.png', '/og-image.jpg', '/site.webmanifest'] as $file) {
            $this->assertFileExists(public_path($file));
        }
        $this->assertIsArray(json_decode((string) file_get_contents(public_path('site.webmanifest')), true));
    }
}
