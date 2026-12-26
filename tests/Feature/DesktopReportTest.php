<?php

namespace Tests\Feature;

use App\Models\Profile;
use App\Models\Report;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class DesktopReportTest extends TestCase
{
    use RefreshDatabase;

    private function desktopReport(User $reporter, Profile $profile): Report
    {
        return Report::create([
            'reporter_id' => $reporter->id,
            'reportable_type' => Profile::class,
            'reportable_id' => $profile->id,
            'reason' => 'other',
            'details' => 'Please review this desktop.',
        ]);
    }

    private function admin(): User
    {
        $admin = User::factory()->create();
        $admin->role = 'admin';
        $admin->save();

        return $admin;
    }

    public function test_authenticated_user_can_report_another_users_desktop(): void
    {
        $reporter = User::factory()->create();
        $target = User::factory()->create();

        $response = $this->actingAs($reporter)->postJson(route('reports.store'), [
            'reportable_type' => 'desktop',
            'reportable_id' => $target->profile->id,
            'reason' => 'other',
            'details' => 'Please review this desktop.',
        ]);

        $response->assertOk()->assertJsonPath('success', true);
        $this->assertDatabaseHas('reports', [
            'reporter_id' => $reporter->id,
            'reportable_type' => Profile::class,
            'reportable_id' => $target->profile->id,
            'status' => 'pending',
        ]);

        $this->get(route('profile.show', $target))
            ->assertOk()
            ->assertSee('Report Desktop')
            ->assertSee("openReportModal('desktop', {$target->profile->id})", false);
        $this->get(route('profile.show', $reporter))
            ->assertOk()
            ->assertDontSee('Report Desktop');
    }

    public function test_guest_cannot_create_a_desktop_report(): void
    {
        $target = User::factory()->create();

        $this->postJson(route('reports.store'), [
            'reportable_type' => 'desktop',
            'reportable_id' => $target->profile->id,
            'reason' => 'other',
        ])->assertUnauthorized();
    }

    public function test_admin_removes_wallpaper_without_deleting_profile_or_user(): void
    {
        $admin = $this->admin();
        $reporter = User::factory()->create();
        $target = User::factory()->create();
        $target->profile()->update([
            'wallpaper_type' => 'color',
            'wallpaper_value' => 'blue',
            'wallpaper_mode' => 'fill',
        ]);
        $report = $this->desktopReport($reporter, $target->profile);

        $this->actingAs($admin)->from(route('admin.reports.index'))->post(route('admin.reports.remove-wallpaper', $report))
            ->assertRedirect(route('admin.reports.index'));

        $this->assertDatabaseHas('profiles', [
            'id' => $target->profile->id,
            'user_id' => $target->id,
            'wallpaper_type' => null,
            'wallpaper_value' => null,
            'wallpaper_mode' => null,
        ]);
        $this->assertDatabaseHas('users', ['id' => $target->id]);
        $this->assertDatabaseHas('reports', [
            'id' => $report->id,
            'status' => 'actioned',
            'reviewed_by' => $admin->id,
        ]);
    }

    public function test_uploaded_wallpaper_moves_to_private_storage_as_evidence(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $admin = $this->admin();
        $reporter = User::factory()->create();
        $target = User::factory()->create();
        $path = "wallpapers/{$target->id}/desktop-art.jpg";
        Storage::disk('public')->put($path, 'wallpaper bytes');
        $target->profile()->update([
            'wallpaper_type' => 'upload',
            'wallpaper_value' => $path,
            'wallpaper_mode' => 'fill',
        ]);
        $report = $this->desktopReport($reporter, $target->profile);

        $this->actingAs($admin)->post(route('admin.reports.remove-wallpaper', $report))->assertRedirect();

        Storage::disk('public')->assertMissing($path);
        Storage::disk('local')->assertExists("private/reported-wallpapers/{$target->id}/desktop-art.jpg");
        $this->assertDatabaseHas('profiles', [
            'id' => $target->profile->id,
            'wallpaper_type' => null,
            'wallpaper_value' => null,
            'wallpaper_mode' => null,
        ]);
    }

    public function test_missing_uploaded_wallpaper_does_not_block_removal(): void
    {
        Storage::fake('public');
        Storage::fake('local');
        $admin = $this->admin();
        $reporter = User::factory()->create();
        $target = User::factory()->create();
        $target->profile()->update([
            'wallpaper_type' => 'upload',
            'wallpaper_value' => "wallpapers/{$target->id}/missing.jpg",
            'wallpaper_mode' => 'fill',
        ]);
        $report = $this->desktopReport($reporter, $target->profile);

        $this->actingAs($admin)->post(route('admin.reports.remove-wallpaper', $report))
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertNull($target->profile->fresh()->wallpaper_type);
        $this->assertSame('actioned', $report->fresh()->status);
    }

    public function test_non_admin_cannot_remove_a_desktop_wallpaper(): void
    {
        $user = User::factory()->create();
        $reporter = User::factory()->create();
        $target = User::factory()->create();
        $target->profile()->update([
            'wallpaper_type' => 'color',
            'wallpaper_value' => 'blue',
            'wallpaper_mode' => 'fill',
        ]);
        $report = $this->desktopReport($reporter, $target->profile);

        $this->actingAs($user)->post(route('admin.reports.remove-wallpaper', $report))->assertForbidden();

        $this->assertSame('color', $target->profile->fresh()->wallpaper_type);
        $this->assertSame('pending', $report->fresh()->status);
    }
}
