<?php

namespace Tests\Feature;

use App\Services\DesktopRegistry;
use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class DesktopRegistryTest extends TestCase
{
    public function test_default_layout_has_exactly_four_complete_widgets(): void
    {
        $layout = DesktopRegistry::defaultLayout();

        $this->assertCount(4, $layout);

        foreach ($layout as $widget) {
            $keys = array_keys($widget);
            sort($keys);
            $expectedKeys = ['id', 'type', 'view', 'x', 'y', 'w', 'h'];
            sort($expectedKeys);

            $this->assertSame(
                $expectedKeys,
                $keys
            );
            $this->assertCount(7, $widget);
        }
    }

    public function test_default_layout_widget_types_and_views_exist(): void
    {
        foreach (DesktopRegistry::defaultLayout() as $widget) {
            $this->assertArrayHasKey($widget['type'], DesktopRegistry::WIDGETS);
            $this->assertArrayHasKey(
                $widget['view'],
                DesktopRegistry::WIDGETS[$widget['type']]['views']
            );
        }
    }

    public function test_default_layout_sizes_come_from_each_view_default_size(): void
    {
        foreach (DesktopRegistry::defaultLayout() as $widget) {
            $view = DesktopRegistry::WIDGETS[$widget['type']]['views'][$widget['view']];
            $expected = $view['sizes'][$view['default_size']];

            $this->assertSame($expected['w'], $widget['w']);
            $this->assertSame($expected['h'], $widget['h']);
        }
    }

    public function test_default_widgets_do_not_overlap(): void
    {
        $layout = DesktopRegistry::defaultLayout();

        foreach ($layout as $i => $first) {
            foreach (array_slice($layout, $i + 1) as $second) {
                $intersects = $first['x'] < $second['x'] + $second['w']
                    && $first['x'] + $first['w'] > $second['x']
                    && $first['y'] < $second['y'] + $second['h']
                    && $first['y'] + $first['h'] > $second['y'];

                $this->assertFalse(
                    $intersects,
                    "Widgets {$first['id']} and {$second['id']} overlap"
                );
            }
        }
    }

    public function test_default_widgets_fit_inside_the_grid(): void
    {
        foreach (DesktopRegistry::defaultLayout() as $widget) {
            $this->assertLessThanOrEqual(
                DesktopRegistry::GRID['columns'],
                $widget['x'] + $widget['w'],
                "Widget {$widget['id']} exceeds the grid columns"
            );
            $this->assertLessThanOrEqual(
                DesktopRegistry::GRID['rows'],
                $widget['y'] + $widget['h'],
                "Widget {$widget['id']} exceeds the grid rows"
            );
        }
    }

    public function test_icon_slots_wrap_at_the_expected_columns(): void
    {
        $this->assertSame(['x' => 0, 'y' => 0], DesktopRegistry::iconSlot(0));
        $this->assertSame(['x' => 0, 'y' => 12], DesktopRegistry::iconSlot(6));
        $this->assertSame(['x' => 2, 'y' => 0], DesktopRegistry::iconSlot(7));
    }

    public function test_feature_icons_have_exactly_the_expected_entries_and_keys(): void
    {
        $this->assertCount(4, DesktopRegistry::FEATURE_ICONS);

        foreach (DesktopRegistry::FEATURE_ICONS as $key => $icon) {
            $this->assertSame(
                ['label', 'icon', 'route', 'badge'],
                array_keys($icon),
                "Feature icon {$key} has unexpected keys"
            );
        }
    }

    public function test_every_feature_icon_route_name_exists(): void
    {
        foreach (DesktopRegistry::FEATURE_ICONS as $key => $icon) {
            $route = $icon['route'];

            $this->assertTrue(
                Route::has($route),
                "Feature icon {$key} references missing route name {$route}"
            );
        }
    }
}
