<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\DesktopData;
use App\Services\DesktopRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DesktopEditTest extends TestCase
{
    use RefreshDatabase;

    public function test_customize_entry_is_present_on_the_authenticated_desktop_home(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('profile.index'))
            ->assertOk()
            ->assertSee('Customize')
            ->assertSee('data-desktop-customize-open', false);
    }

    public function test_moved_widget_payload_is_saved_and_read_back_without_clearing_wallpaper(): void
    {
        $user = User::factory()->create();
        $user->profile()->update([
            'wallpaper_type' => 'color',
            'wallpaper_value' => 'blue',
            'wallpaper_mode' => 'fill',
        ]);

        $widgets = DesktopRegistry::defaultLayout();
        $widgets[0]['x'] = 0;
        $payload = [
            'widgets' => $widgets,
            'icons' => [],
            'hidden_icons' => [],
        ];

        $this->actingAs($user)
            ->patchJson(route('profile.desktop.update'), ['layout' => $payload])
            ->assertOk()
            ->assertJson(['ok' => true]);

        $desktop = app(DesktopData::class)->for($user->fresh());
        $this->assertSame(0, $desktop['widgets'][0]['x']);
        $this->assertSame('blue', $desktop['wallpaper']['value']);
        $this->assertSame(DesktopRegistry::LAYOUT_VERSION, $user->profile()->value('desktop_layout_version'));
    }
}
