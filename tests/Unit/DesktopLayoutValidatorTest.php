<?php

namespace Tests\Unit;

use App\Services\DesktopLayoutValidator;
use App\Services\DesktopRegistry;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DesktopLayoutValidatorTest extends TestCase
{
    private const ALLOWED = ['feed', 'messages', 'friends', 'tunes', 'space:7'];

    private function layout(array $overrides = []): array
    {
        return $overrides + [
            'widgets'      => DesktopRegistry::defaultLayout(),
            'icons'        => [['key' => 'feed', 'x' => 0, 'y' => 0], ['key' => 'space:7', 'x' => 0, 'y' => 2]],
            'hidden_icons' => ['tunes'],
        ];
    }

    private function widget(array $overrides = []): array
    {
        return $overrides + ['id' => 'w1', 'type' => 'albums', 'view' => 'vinyl', 'x' => 5, 'y' => 0, 'w' => 10, 'h' => 6];
    }

    private function assertRejected(array $layout, string $field): void
    {
        try {
            (new DesktopLayoutValidator())->validate($layout, self::ALLOWED);
            $this->fail("Expected a validation error on $field");
        } catch (ValidationException $e) {
            $this->assertSame(422, $e->status);
            $this->assertArrayHasKey($field, $e->errors());
        }
    }

    public function test_default_layout_with_default_icons_is_valid(): void
    {
        $icons = [];
        foreach (array_keys(DesktopRegistry::FEATURE_ICONS) as $i => $key) {
            $icons[] = ['key' => $key] + DesktopRegistry::iconSlot($i);
        }

        $clean = (new DesktopLayoutValidator())->validate(
            $this->layout(['icons' => $icons, 'hidden_icons' => []]),
            self::ALLOWED
        );

        $this->assertCount(4, $clean['widgets']);
        $this->assertSame(['id', 'type', 'view', 'x', 'y', 'w', 'h'], array_keys($clean['widgets'][0]));
    }

    public function test_registered_sizes(): void
    {
        $sizes = [];
        foreach (DesktopRegistry::WIDGETS as $type => $widget) {
            $sizes[$type] = array_keys($widget['views'][$widget['default_view']]['sizes']);
        }

        $this->assertSame(
            ['albums' => ['S', 'M', 'L'], 'songs' => ['M', 'L'], 'artists' => ['M', 'L'], 'friends' => ['S', 'M', 'L']],
            $sizes
        );
    }

    public function test_bad_widgets_are_rejected(): void
    {
        $cases = [
            'type'  => ['type' => 'weather'],
            'view'  => ['view' => 'jukebox'],
            'w'     => ['w' => 11],
            'x'     => ['x' => 15],
            'id'    => ['id' => '<b>'],
        ];

        foreach ($cases as $field => $override) {
            $this->assertRejected($this->layout(['widgets' => [$this->widget($override)], 'icons' => []]), "layout.widgets.0.$field");
        }
    }

    public function test_coordinates_must_be_non_negative_integers(): void
    {
        foreach ([-1, '5', 5.5, null] as $x) {
            $this->assertRejected($this->layout(['widgets' => [$this->widget(['x' => $x])], 'icons' => []]), 'layout.widgets.0.x');
        }
    }

    public function test_only_one_widget_per_type_and_unique_ids(): void
    {
        $this->assertRejected(
            $this->layout(['widgets' => [$this->widget(), $this->widget(['id' => 'w2', 'y' => 7])], 'icons' => []]),
            'layout.widgets.1.type'
        );
        $this->assertRejected(
            $this->layout(['widgets' => [$this->widget(), $this->widget(['type' => 'friends', 'view' => 'buddy-cards', 'y' => 7, 'w' => 4])], 'icons' => []]),
            'layout.widgets.1.id'
        );
    }

    public function test_overlaps_are_rejected_between_every_kind_of_item(): void
    {
        $friends = ['id' => 'w2', 'type' => 'friends', 'view' => 'buddy-cards', 'x' => 14, 'y' => 5, 'w' => 4, 'h' => 4];

        $this->assertRejected($this->layout(['widgets' => [$this->widget(), $friends], 'icons' => []]), 'layout.widgets.1.x');
        $this->assertRejected($this->layout(['icons' => [['key' => 'feed', 'x' => 6, 'y' => 1]]]), 'layout.icons.0.x');
        $this->assertRejected(
            $this->layout(['icons' => [['key' => 'feed', 'x' => 0, 'y' => 0], ['key' => 'friends', 'x' => 1, 'y' => 1]]]),
            'layout.icons.1.x'
        );
    }

    public function test_icons_must_belong_to_the_user_and_appear_once(): void
    {
        $this->assertRejected($this->layout(['icons' => [['key' => 'space:8', 'x' => 0, 'y' => 0]]]), 'layout.icons.0.key');
        $this->assertRejected($this->layout(['hidden_icons' => ['space:8']]), 'layout.hidden_icons.0');
        $this->assertRejected($this->layout(['hidden_icons' => ['feed']]), 'layout.hidden_icons.0');
    }

    public function test_unexpected_fields_are_rejected(): void
    {
        $this->assertRejected($this->layout(['html' => '<p>']), 'layout');
        $this->assertRejected($this->layout(['widgets' => [$this->widget(['html' => 'x'])]]), 'layout.widgets.0');
    }

    public function test_wallpaper_keys_and_default(): void
    {
        $validator = new DesktopLayoutValidator();

        $this->assertNull($validator->validateWallpaper(['type' => null], 1)['value']);
        $this->assertSame('blue', $validator->validateWallpaper(['type' => 'color', 'value' => 'blue', 'mode' => 'fill'], 1)['value']);

        $this->expectException(ValidationException::class);
        $validator->validateWallpaper(['type' => 'color', 'value' => '#ff0000', 'mode' => 'fill'], 1);
    }

    public function test_uploaded_wallpaper_must_be_your_own_existing_file(): void
    {
        Storage::fake('public');
        Storage::disk('public')->put('wallpapers/1/mine.jpg', 'x');
        Storage::disk('public')->put('wallpapers/2/theirs.jpg', 'x');
        $validator = new DesktopLayoutValidator();
        $pick = fn (string $path) => ['type' => 'upload', 'value' => $path, 'mode' => 'fill'];

        $this->assertSame('wallpapers/1/mine.jpg', $validator->validateWallpaper($pick('wallpapers/1/mine.jpg'), 1)['value']);

        foreach (['wallpapers/2/theirs.jpg', 'wallpapers/1/../2/theirs.jpg', 'wallpapers/1/missing.jpg'] as $path) {
            try {
                $validator->validateWallpaper($pick($path), 1);
                $this->fail("Accepted $path");
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('wallpaper.value', $e->errors());
            }
        }
    }
}
