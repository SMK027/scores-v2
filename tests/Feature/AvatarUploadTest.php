<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AvatarUploadTest extends TestCase
{
    use RefreshDatabase;

    private function update($user, UploadedFile $file)
    {
        return $this->actingAs($user)->post('/profile/edit', [
            'username' => $user->username, 'email' => $user->email, 'bio' => '', 'avatar' => $file,
        ]);
    }

    public function test_php_file_disguised_as_image_is_rejected(): void
    {
        $user = $this->createUser();
        $file = UploadedFile::fake()->createWithContent('shell.php', '<?php echo "x";');

        $this->update($user, $file)->assertRedirect('/profile/edit');

        $this->assertNull(DB::table('users')->where('id', $user->id)->value('avatar'));
        $this->assertEmpty(glob(public_path('uploads/*.php')));
    }

    public function test_image_with_php_extension_is_stored_with_image_extension(): void
    {
        $user = $this->createUser();
        $png = UploadedFile::fake()->image('photo.png', 64, 64);
        $file = UploadedFile::fake()->createWithContent('photo.php', file_get_contents($png->getRealPath()));

        $this->update($user, $file)->assertRedirect('/profile');

        $avatar = DB::table('users')->where('id', $user->id)->value('avatar');
        $this->assertMatchesRegularExpression('#^/uploads/avatar_\d+_[A-Za-z0-9]{24}\.png$#', $avatar);
        $this->assertFileExists(public_path(ltrim($avatar, '/')));

        @unlink(public_path(ltrim($avatar, '/')));
    }
}
