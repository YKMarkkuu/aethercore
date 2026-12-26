<?php

namespace Tests\Feature;

use App\Models\Space;
use App\Models\SpaceMember;
use App\Models\User;
use App\Services\DesktopData;
use App\Services\DesktopRegistry;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class DesktopCustomizeTest extends TestCase
{
    use RefreshDatabase;

    private function layout(array $overrides = []): array
    {
        return $overrides + [
            'widgets' => DesktopRegistry::defaultLayout(),
            'icons' => [],
            'hidden_icons' => [],
        ];
    }

    public function test_valid_save_persists_layout_version_and_wallpaper_and_is_used_by_desktop_data(): void
    {
        $user = User::factory()->create();
        $layout = $this->layout([
            'widgets' => array_replace(DesktopRegistry::defaultLayout(), [
                0 => array_replace(DesktopRegistry::defaultLayout()[0], ['x' => 0]),
            ]),
        ]);

        $this->actingAs($user)->patch(route('profile.desktop.update'), [
            'layout' => $layout,
            'wallpaper' => ['type' => 'preset', 'value' => 'dusk-hills', 'mode' => 'fill'],
        ])->assertOk()->assertJson(['ok' => true]);

        $profile = $user->profile()->firstOrFail();
        $this->assertEquals($layout, $profile->desktop_layout);
        $this->assertSame(DesktopRegistry::LAYOUT_VERSION, $profile->desktop_layout_version);
        $this->assertSame('preset', $profile->wallpaper_type);
        $this->assertSame('dusk-hills', $profile->wallpaper_value);
        $this->assertSame('fill', $profile->wallpaper_mode);

        $desktop = app(DesktopData::class)->for($user->fresh());
        $this->assertSame(0, $desktop['widgets'][0]['x']);
        $this->assertSame('Top 8 Albums', $desktop['widgets'][0]['title']);
        $this->assertSame('partials.profile.top-albums-vinyl', $desktop['widgets'][0]['partial']);
        $this->assertSame([
            'type' => 'preset',
            'value' => 'dusk-hills',
            'mode' => 'fill',
        ], $desktop['wallpaper']);
    }

    public function test_null_layout_resets_to_database_null_and_uses_default_layout(): void
    {
        $user = User::factory()->create();
        $user->profile()->update([
            'desktop_layout' => $this->layout(),
            'desktop_layout_version' => DesktopRegistry::LAYOUT_VERSION,
        ]);

        $this->actingAs($user)->patchJson(route('profile.desktop.update'), [
            'layout' => null,
        ])->assertOk();

        $profile = $user->profile()->firstOrFail();
        $this->assertNull($profile->desktop_layout);
        $this->assertNull($profile->desktop_layout_version);
        $this->assertEquals(
            DesktopRegistry::defaultLayout(),
            array_map(function (array $widget): array {
                return array_intersect_key($widget, array_flip(['id', 'type', 'view', 'x', 'y', 'w', 'h']));
            }, app(DesktopData::class)->for($user->fresh())['widgets'])
        );
    }

    public function test_invalid_layout_and_wallpaper_values_return_422(): void
    {
        $user = User::factory()->create();
        $base = DesktopRegistry::defaultLayout();
        $invalidLayouts = [
            $this->layout(['widgets' => [array_replace($base[0], ['type' => 'unknown'])]]),
            $this->layout(['widgets' => [array_replace($base[0], ['x' => 15])]]),
            $this->layout(['widgets' => [$base[0], array_replace($base[1], ['x' => 10])]]),
            $this->layout(['widgets' => [$base[0], array_replace($base[1], [
                'id' => 'w2',
                'type' => 'albums',
                'view' => 'vinyl',
                'y' => 7,
                'w' => 10,
                'h' => 6,
            ])]]),
            $this->layout(['icons' => [['key' => 'space:999', 'x' => 0, 'y' => 0]]]),
        ];

        foreach ($invalidLayouts as $layout) {
            $this->actingAs($user)->patchJson(route('profile.desktop.update'), ['layout' => $layout])
                ->assertUnprocessable();
        }

        $this->actingAs($user)->patchJson(route('profile.desktop.update'), [
            'layout' => $this->layout(),
            'wallpaper' => ['type' => 'color', 'value' => '#ff0000', 'mode' => 'fill'],
        ])->assertUnprocessable();
    }

    public function test_stale_space_icon_is_dropped_after_leaving_the_space(): void
    {
        $user = User::factory()->create();
        $owner = User::factory()->create();
        $space = Space::create(['owner_id' => $owner->id, 'name' => 'Member Space']);
        SpaceMember::create(['space_id' => $space->id, 'user_id' => $user->id, 'role' => 'member']);

        $this->actingAs($user)->patchJson(route('profile.desktop.update'), [
            'layout' => $this->layout([
                'icons' => [['key' => 'space:' . $space->id, 'x' => 0, 'y' => 0]],
            ]),
        ])->assertOk();

        $user->spaces()->detach($space->id);

        $desktop = app(DesktopData::class)->for($user->fresh());
        $this->assertNotContains('space:' . $space->id, array_column($desktop['icons'], 'key'));
        $this->assertSame([], $desktop['hidden_icons']);
    }

    public function test_guest_cannot_update_desktop(): void
    {
        $this->patch(route('profile.desktop.update'), ['layout' => null])
            ->assertRedirect(route('login'));
    }

    public function test_update_only_changes_the_authenticated_users_profile(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($user)->patchJson(route('profile.desktop.update'), [
            'layout' => $this->layout(),
        ])->assertOk();

        $this->assertNotNull($user->profile()->value('desktop_layout'));
        $this->assertNull($other->profile()->value('desktop_layout'));
    }
}
