<?php

namespace App\Services;

use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

/**
 * All-or-nothing validation for saved desktops. Any problem throws a 422
 * and nothing is written. Returns a clean copy containing only known keys.
 */
class DesktopLayoutValidator
{
    private const LAYOUT_KEYS = ['widgets', 'icons', 'hidden_icons'];
    private const WIDGET_KEYS = ['id', 'type', 'view', 'x', 'y', 'w', 'h'];
    private const ICON_KEYS = ['key', 'x', 'y'];

    /** @var array<string, true> grid cells already taken, keyed "x:y" */
    private array $taken = [];

    /** @param string[] $allowedIconKeys feature keys plus "space:ID" for the user's Spaces */
    public function validate(array $layout, array $allowedIconKeys): array
    {
        $this->taken = [];
        $this->exactKeys($layout, self::LAYOUT_KEYS, 'layout');

        foreach (self::LAYOUT_KEYS as $key) {
            if (! is_array($layout[$key]) || ! array_is_list($layout[$key])) {
                $this->fail("layout.$key", 'Must be a list.');
            }
        }

        $widgets = $this->widgets($layout['widgets']);
        [$icons, $placed] = $this->icons($layout['icons'], $allowedIconKeys);

        return [
            'widgets'      => $widgets,
            'icons'        => $icons,
            'hidden_icons' => $this->hiddenIcons($layout['hidden_icons'], $allowedIconKeys, $placed),
        ];
    }

    /**
     * ['type' => null] means the default wallpaper.
     *
     * @return array{type: ?string, value: ?string, mode: ?string}
     */
    public function validateWallpaper(array $wallpaper, int $userId): array
    {
        $type = $wallpaper['type'] ?? null;

        if ($type === null) {
            return ['type' => null, 'value' => null, 'mode' => null];
        }

        $value = $wallpaper['value'] ?? null;
        $mode = $wallpaper['mode'] ?? null;

        if (! in_array($mode, DesktopRegistry::WALLPAPER_MODES, true)) {
            $this->fail('wallpaper.mode', 'Unknown display mode.');
        }

        if ($type === 'upload') {
            // The path must be a file in this user's own folder.
            $pattern = '#\Awallpapers/' . $userId . '/[A-Za-z0-9_-]+\.(jpe?g|png|webp|gif)\z#';
            if (! is_string($value) || ! preg_match($pattern, $value) || ! Storage::disk('public')->exists($value)) {
                $this->fail('wallpaper.value', 'That upload is not available.');
            }
        } else {
            $options = is_string($type) ? (DesktopRegistry::WALLPAPERS[$type] ?? null) : null;
            if ($options === null) {
                $this->fail('wallpaper.type', 'Unknown wallpaper type.');
            }
            if (! in_array($value, $options, true)) {
                $this->fail('wallpaper.value', 'Unknown wallpaper.');
            }
        }

        return ['type' => $type, 'value' => $value, 'mode' => $mode];
    }

    private function widgets(array $widgets): array
    {
        $ids = [];
        $types = [];
        $clean = [];

        foreach ($widgets as $i => $widget) {
            $at = "layout.widgets.$i";
            $this->exactKeys($widget, self::WIDGET_KEYS, $at);
            ['id' => $id, 'type' => $type, 'view' => $view] = $widget;

            if (! is_string($id) || ! preg_match('/\A[a-z0-9-]{1,32}\z/', $id) || isset($ids[$id])) {
                $this->fail("$at.id", 'Widget ids must be unique.');
            }
            $definition = is_string($type) ? (DesktopRegistry::WIDGETS[$type] ?? null) : null;
            if ($definition === null) {
                $this->fail("$at.type", 'Unknown widget type.');
            }
            if (isset($types[$type])) {
                $this->fail("$at.type", 'Only one widget of each type is allowed.');
            }
            $viewDefinition = is_string($view) ? ($definition['views'][$view] ?? null) : null;
            if ($viewDefinition === null) {
                $this->fail("$at.view", 'Unknown view for this widget.');
            }
            if (DesktopRegistry::isLocked($viewDefinition)) {
                $this->fail("$at.view", 'That view is locked.');
            }
            if (! in_array(['w' => $widget['w'], 'h' => $widget['h']], array_values($viewDefinition['sizes']), true)) {
                $this->fail("$at.w", 'That size is not available for this view.');
            }

            $this->occupy($widget['x'], $widget['y'], $widget['w'], $widget['h'], $at);

            $ids[$id] = $types[$type] = true;
            $clean[] = array_replace(array_flip(self::WIDGET_KEYS), $widget);
        }

        return $clean;
    }

    /** @return array{0: array, 1: array<string, true>} */
    private function icons(array $icons, array $allowed): array
    {
        $placed = [];
        $clean = [];

        foreach ($icons as $i => $icon) {
            $at = "layout.icons.$i";
            $this->exactKeys($icon, self::ICON_KEYS, $at);
            $key = $icon['key'];

            if (! is_string($key) || ! in_array($key, $allowed, true) || isset($placed[$key])) {
                $this->fail("$at.key", 'Unknown or repeated icon.');
            }

            $this->occupy($icon['x'], $icon['y'], DesktopRegistry::ICON_SIZE['w'], DesktopRegistry::ICON_SIZE['h'], $at);

            $placed[$key] = true;
            $clean[] = array_replace(array_flip(self::ICON_KEYS), $icon);
        }

        return [$clean, $placed];
    }

    private function hiddenIcons(array $hidden, array $allowed, array $placed): array
    {
        $seen = [];

        foreach ($hidden as $i => $key) {
            if (! is_string($key) || ! in_array($key, $allowed, true) || isset($placed[$key]) || isset($seen[$key])) {
                $this->fail("layout.hidden_icons.$i", 'Unknown, repeated or also placed icon.');
            }
            $seen[$key] = true;
        }

        return $hidden;
    }

    /** Bounds check, then claim every cell so nothing can overlap. */
    private function occupy(mixed $x, mixed $y, int $w, int $h, string $at): void
    {
        if (! is_int($x) || ! is_int($y) || $x < 0 || $y < 0
            || $x > DesktopRegistry::GRID['columns'] - $w
            || $y > DesktopRegistry::GRID['rows'] - $h) {
            $this->fail("$at.x", 'Position is outside the desktop grid.');
        }

        for ($column = $x; $column < $x + $w; $column++) {
            for ($row = $y; $row < $y + $h; $row++) {
                if (isset($this->taken["$column:$row"])) {
                    $this->fail("$at.x", 'Items on the desktop cannot overlap.');
                }
                $this->taken["$column:$row"] = true;
            }
        }
    }

    private function exactKeys(mixed $value, array $keys, string $at): void
    {
        if (! is_array($value)
            || count($value) !== count($keys)
            || array_diff($keys, array_keys($value)) !== []) {
            $this->fail($at, 'Missing or unexpected fields.');
        }
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
