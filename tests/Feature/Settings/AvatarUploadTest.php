<?php

namespace Tests\Feature\Settings;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AvatarUploadTest extends TestCase
{
    use RefreshDatabase;

    public function test_user_can_upload_an_avatar()
    {
        Storage::fake('public');
        $user = User::factory()->create();

        $response = $this
            ->actingAs($user)
            ->post('/settings/profile/avatar', [
                'avatar' => UploadedFile::fake()->image('avatar.jpg', 300, 300),
            ]);

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/settings/profile');

        $this->assertCount(1, $user->refresh()->getMedia('avatar'));
        $this->assertNotNull($user->avatar);
    }

    public function test_uploading_a_new_avatar_replaces_the_previous_one()
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $id = $user->id;

        // Re-resolve a fresh user instance per request to mirror real HTTP,
        // where each request loads the authenticated user afresh from the
        // session (the single-file cleanup reads the model's media relation).
        $this->actingAs(User::find($id))->post('/settings/profile/avatar', [
            'avatar' => UploadedFile::fake()->image('first.jpg', 300, 300),
        ]);

        $this->actingAs(User::find($id))->post('/settings/profile/avatar', [
            'avatar' => UploadedFile::fake()->image('second.png', 300, 300),
        ]);

        $media = User::find($id)->getMedia('avatar');
        $this->assertCount(1, $media);
        $this->assertSame('second.png', $media->first()->file_name);
    }

    public function test_user_can_remove_their_avatar()
    {
        Storage::fake('public');
        $user = User::factory()->create();

        $this->actingAs($user)->post('/settings/profile/avatar', [
            'avatar' => UploadedFile::fake()->image('avatar.jpg', 300, 300),
        ]);
        $this->assertCount(1, $user->refresh()->getMedia('avatar'));

        $response = $this
            ->actingAs($user)
            ->delete('/settings/profile/avatar');

        $response
            ->assertSessionHasNoErrors()
            ->assertRedirect('/settings/profile');

        $this->assertCount(0, $user->refresh()->getMedia('avatar'));
        $this->assertNull($user->avatar);
    }

    public function test_avatar_is_required_on_upload()
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from('/settings/profile')
            ->post('/settings/profile/avatar', [])
            ->assertSessionHasErrors('avatar')
            ->assertRedirect('/settings/profile');
    }

    public function test_avatar_must_be_an_allowed_image_type()
    {
        Storage::fake('public');
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from('/settings/profile')
            ->post('/settings/profile/avatar', [
                'avatar' => UploadedFile::fake()->create('document.pdf', 100, 'application/pdf'),
            ])
            ->assertSessionHasErrors('avatar');

        $this->assertCount(0, $user->refresh()->getMedia('avatar'));
    }

    public function test_image_with_a_non_image_filename_extension_is_rejected()
    {
        Storage::fake('public');
        $user = User::factory()->create();

        // Real JPEG bytes carried under a ".php" filename. Validation guards the
        // client extension, so this is rejected before it ever reaches storage —
        // no unsafe extension is ever persisted.
        $path = tempnam(sys_get_temp_dir(), 'avatar').'.jpg';
        $image = imagecreatetruecolor(300, 300);
        imagejpeg($image, $path);
        imagedestroy($image);

        $upload = new UploadedFile($path, 'avatar.php', 'image/jpeg', null, true);

        $this->actingAs($user)
            ->from('/settings/profile')
            ->post('/settings/profile/avatar', ['avatar' => $upload])
            ->assertSessionHasErrors('avatar');

        $this->assertCount(0, $user->refresh()->getMedia('avatar'));
    }

    public function test_large_image_is_accepted_and_downscaled()
    {
        Storage::fake('public');
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post('/settings/profile/avatar', [
                // Oversized dimensions — accepted, not rejected.
                'avatar' => UploadedFile::fake()->image('huge.jpg', 4000, 3000),
            ])
            ->assertSessionHasNoErrors()
            ->assertRedirect('/settings/profile');

        $media = $user->refresh()->getFirstMedia('avatar');
        $this->assertNotNull($media);

        // The stored original is scaled so its longest edge is within bounds.
        [$width, $height] = getimagesize($media->getPath());
        $this->assertLessThanOrEqual(1024, max($width, $height));
    }

    public function test_image_beyond_the_byte_size_cap_is_rejected()
    {
        Storage::fake('public');
        $user = User::factory()->create();

        // Within the dimension cap but over the 10 MB byte ceiling — rejected
        // before it reaches storage.
        $oversized = UploadedFile::fake()->image('big.jpg', 1000, 1000)->size(11 * 1024);

        $this->actingAs($user)
            ->from('/settings/profile')
            ->post('/settings/profile/avatar', ['avatar' => $oversized])
            ->assertSessionHasErrors('avatar');

        $this->assertCount(0, $user->refresh()->getMedia('avatar'));
    }

    public function test_image_beyond_the_dimension_safety_net_is_rejected()
    {
        Storage::fake('public');
        $user = User::factory()->create();

        $this->actingAs($user)
            ->from('/settings/profile')
            ->post('/settings/profile/avatar', [
                // Beyond the 4000px cap — rejected before decoding.
                'avatar' => UploadedFile::fake()->image('bomb.jpg', 5000, 5000),
            ])
            ->assertSessionHasErrors('avatar');

        $this->assertCount(0, $user->refresh()->getMedia('avatar'));
    }

    public function test_guest_cannot_upload_an_avatar()
    {
        Storage::fake('public');

        $this->post('/settings/profile/avatar', [
            'avatar' => UploadedFile::fake()->image('avatar.jpg', 300, 300),
        ])->assertRedirect('/login');
    }

    public function test_guest_cannot_remove_an_avatar()
    {
        $this->delete('/settings/profile/avatar')->assertRedirect('/login');
    }
}
