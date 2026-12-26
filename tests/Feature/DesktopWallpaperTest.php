<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\DesktopData;
use App\Services\DesktopRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DesktopWallpaperTest extends TestCase
{
    use RefreshDatabase;

    public function test_valid_wallpaper_upload_is_stored_in_the_users_public_folder(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();

        $response = $this->actingAs($user)->postJson(route('profile.wallpaper.upload'), [
            'wallpaper' => UploadedFile::fake()->image('desktop.png'),
        ])->assertOk()->assertJsonStructure(['path']);

        $path = $response->json('path');
        $this->assertStringStartsWith("wallpapers/{$user->id}/", $path);
        Storage::disk('public')->assertExists($path);

        $wallpaper = ['type' => 'upload', 'value' => $path, 'mode' => 'fill'];
        $this->actingAs($user)->patchJson(route('profile.desktop.update'), [
            'layout' => [
                'widgets' => DesktopRegistry::defaultLayout(),
                'icons' => [],
                'hidden_icons' => [],
            ],
            'wallpaper' => $wallpaper,
        ])->assertOk();

        $this->assertSame($wallpaper, app(DesktopData::class)->for($user->fresh())['wallpaper']);

        $this->actingAs($user)->get(route('profile.index'))
            ->assertOk()
            ->assertSee('data-wallpaper-type="upload"', false)
            ->assertSee('data-wallpaper-value="' . $path . '"', false)
            ->assertSee("background-image: url('/storage/{$path}')", false);
    }

    public function test_svg_wallpaper_upload_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('profile.wallpaper.upload'), [
            'wallpaper' => UploadedFile::fake()->create('vector.svg', 1, 'image/svg+xml'),
        ])->assertUnprocessable();
    }

    public function test_oversized_wallpaper_upload_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('profile.wallpaper.upload'), [
            'wallpaper' => UploadedFile::fake()->create('large.jpg', 5121, 'image/jpeg'),
        ])->assertUnprocessable();
    }

    public function test_wrong_wallpaper_mime_type_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->postJson(route('profile.wallpaper.upload'), [
            'wallpaper' => UploadedFile::fake()->create('notes.txt', 10, 'text/plain'),
        ])->assertUnprocessable();
    }

    public function test_guest_cannot_upload_a_wallpaper(): void
    {
        $this->post(route('profile.wallpaper.upload'), [
            'wallpaper' => UploadedFile::fake()->image('desktop.jpg'),
        ])->assertRedirect(route('login'));
    }

    public function test_preset_color_and_pattern_wallpapers_are_saved_and_read_back(): void
    {
        $user = User::factory()->create();
        $layout = [
            'widgets' => DesktopRegistry::defaultLayout(),
            'icons' => [],
            'hidden_icons' => [],
        ];
        $wallpapers = [
            ['type' => 'preset', 'value' => 'dusk-hills', 'mode' => 'center'],
            ['type' => 'color', 'value' => 'deep-blue', 'mode' => 'fill'],
            ['type' => 'pattern', 'value' => 'weave', 'mode' => 'fill'],
        ];

        foreach ($wallpapers as $wallpaper) {
            $this->actingAs($user)->patchJson(route('profile.desktop.update'), [
                'layout' => $layout,
                'wallpaper' => $wallpaper,
            ])->assertOk()->assertJson(['ok' => true]);

            $this->assertSame($wallpaper, app(DesktopData::class)->for($user->fresh())['wallpaper']);
        }
    }

    public function test_upload_path_from_another_users_folder_is_rejected(): void
    {
        Storage::fake('public');
        $user = User::factory()->create();
        $other = User::factory()->create();
        $path = "wallpapers/{$other->id}/other-user.jpg";
        Storage::disk('public')->put($path, 'image bytes');

        $this->actingAs($user)->patchJson(route('profile.desktop.update'), [
            'layout' => [
                'widgets' => DesktopRegistry::defaultLayout(),
                'icons' => [],
                'hidden_icons' => [],
            ],
            'wallpaper' => ['type' => 'upload', 'value' => $path, 'mode' => 'fill'],
        ])->assertUnprocessable();
    }

    public function test_unknown_wallpaper_mode_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->patchJson(route('profile.desktop.update'), [
            'layout' => [
                'widgets' => DesktopRegistry::defaultLayout(),
                'icons' => [],
                'hidden_icons' => [],
            ],
            'wallpaper' => ['type' => 'preset', 'value' => 'harbor', 'mode' => 'stretch'],
        ])->assertUnprocessable();
    }
}
