<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class DesktopShellTest extends TestCase
{
    use RefreshDatabase;

    public function test_guests_are_redirected_to_login(): void
    {
        $this->get(route('feed'))->assertRedirect(route('login'));
    }

    public function test_every_main_page_renders_inside_the_window_frame(): void
    {
        $user = User::factory()->create();

        foreach (['feed', 'friends.index', 'conversations.index', 'spaces', 'settings.index', 'music'] as $name) {
            $this->actingAs($user)->get(route($name))
                ->assertOk()
                ->assertSee('id="appWindow"', false)
                ->assertSee('id="taskbar"', false)
                ->assertSee('id="startMenu"', false)
                ->assertDontSee('class="sidebar"', false)
                ->assertDontSee('class="right-sidebar"', false);
        }
    }

    public function test_profile_index_renders_the_desktop_with_the_profile_window_open(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('profile.index'))
            ->assertOk()
            ->assertSee('data-desktop-root', false)
            ->assertSee('class="desktop-grid"', false)
            ->assertSee('data-desktop-view-toggle', false)
            ->assertSee('class="desktop-list-view"', false)
            ->assertSee('id="appWindow"', false)
            ->assertSee('data-window-title="Profile"', false)
            ->assertSee('data-win-action="close"', false)
            ->assertSee('data-win-action="minimize"', false)
            ->assertSee('data-desktop-customize-open', false)
            ->assertSee('id="taskbar"', false)
            ->assertSee('id="startMenu"', false)
            ->assertSee('data-desktop-can-customize="true"', false);
    }

    public function test_closed_profile_home_renders_the_desktop_without_a_window(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('profile.index', ['window' => 'closed']))
            ->assertOk()
            ->assertSee('data-desktop-root', false)
            ->assertDontSee('id="appWindow"', false)
            ->assertSee('data-desktop-customize-open', false);
    }

    public function test_own_profile_id_redirects_to_profile_home(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('profile.show', $user))
            ->assertRedirect(route('profile.index'));
    }

    public function test_visiting_another_users_profile_does_not_render_the_desktop(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($user)->get(route('profile.show', $other))
            ->assertOk()
            ->assertDontSee('data-desktop-root', false)
            ->assertSee('id="appWindow"', false);
    }

    public function test_start_menu_profile_links_open_profile_home(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('profile.index'))->assertOk();
        $html = $response->getContent();
        $home = preg_quote(route('profile.index'), '#');

        $this->assertStringContainsString('href="' . route('profile.index') . '" class="start-header"', $html);
        $this->assertMatchesRegularExpression(
            '#<a href="' . $home . '" class="start-item">.*?My Profile</a>#s',
            $html
        );
        $this->assertStringNotContainsString('href="' . route('profile.show', $user) . '" class="start-header"', $html);
    }

    public function test_customize_entry_is_only_rendered_on_the_owners_desktop(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        $this->actingAs($user)->get(route('profile.index'))
            ->assertSee('data-desktop-customize-open', false);

        $this->actingAs($user)->get(route('profile.show', $other))
            ->assertDontSee('data-desktop-customize-open', false);
    }

    public function test_admin_entry_only_appears_for_admins(): void
    {
        $user = User::factory()->create();
        $admin = User::factory()->create();
        $admin->role = 'admin';
        $admin->save();

        $this->actingAs($user)->get(route('feed'))
            ->assertDontSee(route('admin.dashboard'), false);

        $this->actingAs($admin)->get(route('feed'))
            ->assertSee(route('admin.dashboard'), false);
    }

    public function test_create_space_modal_is_available_on_the_spaces_page(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->get(route('spaces'))
            ->assertOk()
            ->assertSee('id="createSpaceModal"', false);
    }

    public function test_start_menu_lists_the_users_spaces_and_the_space_page_has_a_member_panel(): void
    {
        $owner = User::factory()->create();

        $spaceId = $this->actingAs($owner)
            ->postJson(route('spaces.store'), ['name' => 'Desk Space'])
            ->assertOk()
            ->json('space_id');

        $this->actingAs($owner)->get(route('feed'))
            ->assertOk()
            ->assertSee('Desk Space');

        $this->actingAs($owner)->get(route('spaces.show', $spaceId))
            ->assertOk()
            ->assertSee('id="spaceMembersPanel"', false);
    }

    public function test_tray_shows_pending_friend_request_count(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();

        DB::table('friendships')->insert([
            'user_id' => $other->id,
            'friend_id' => $user->id,
            'status' => 'pending',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($user)->get(route('feed'))
            ->assertOk()
            ->assertSee('data-notif-count="1"', false)
            ->assertSee('Friend requests');
    }

    public function test_buddy_list_links_to_a_conversation_for_each_friend(): void
    {
        $user = User::factory()->create();
        $friend = User::factory()->create();

        DB::table('friendships')->insert([
            'user_id' => $user->id,
            'friend_id' => $friend->id,
            'status' => 'accepted',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $this->actingAs($user)->get(route('feed'))
            ->assertOk()
            ->assertSee(route('conversations.start', $friend->id), false);
    }
}
