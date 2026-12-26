<?php

namespace App\Services;

/**
 * Single source of truth for the desktop: grid, widget types, views,
 * size presets, feature icons and the default layout.
 *
 * Coordinates are 0-based grid cells: x = column, y = row.
 * Phase 2 renders defaultLayout() only. Phase 3 stores the same shape.
 */
final class DesktopRegistry
{
    public const GRID = [
        'columns'    => 24,
        'rows'       => 14,
        // Rows never shrink below this; a short viewport scrolls instead
        // of squashing the fixed-height widgets.
        'min_row_px' => 50,
    ];

    public const LAYOUT_VERSION = 1;

    /** Wallpaper keys only, never free hex. CSS and art arrive with the wallpaper step. */
    public const WALLPAPER_MODES = ['fill', 'tile', 'center'];

    public const WALLPAPERS = [
        'preset'  => ['dusk-hills', 'harbor', 'night-sky', 'paper-desk'],
        'color'   => ['blue', 'deep-blue', 'cream', 'grey'],
        'pattern' => ['grid', 'dots', 'weave', 'stripes'],
    ];

    public const ICON_SIZE = ['w' => 2, 'h' => 2];

    /** Icons fill column x=0 top to bottom, then x=2. */
    public const ICONS_PER_COLUMN = 7;

    /** 14 slots minus 4 feature icons. Further Spaces stay in the Start menu. */
    public const MAX_SPACE_ICONS = 10;

    /**
     * source: 'lastfm' widgets are deferred and stale-first; 'local' render inline.
     * data_key: key in the Last.fm payload. data_var: variable the partial expects.
     */
    public const WIDGETS = [
        'albums' => [
            'title'        => 'Top 8 Albums',
            'icon'         => 'disc',
            'source'       => 'lastfm',
            'data_key'     => 'top_albums',
            'data_var'     => 'albums',
            'default_view' => 'vinyl',
            'views'        => [
                'vinyl' => [
                    'partial'      => 'partials.profile.top-albums-vinyl',
                    'default_size' => 'M',
                    'sizes'        => [
                        'S' => ['w' => 8, 'h' => 6],
                        'M' => ['w' => 10, 'h' => 6],
                        'L' => ['w' => 13, 'h' => 8],
                    ],
                ],
            ],
        ],
        'songs' => [
            'title'        => 'Top 8 Songs',
            'icon'         => 'music',
            'source'       => 'lastfm',
            'data_key'     => 'top_songs',
            'data_var'     => 'songs',
            'default_view' => 'cassette',
            'views'        => [
                'cassette' => [
                    'partial'      => 'partials.profile.top-songs-cassette',
                    'default_size' => 'M',
                    'sizes'        => [
                        'M' => ['w' => 6, 'h' => 9],
                        'L' => ['w' => 7, 'h' => 10],
                    ],
                ],
            ],
        ],
        'artists' => [
            'title'        => 'Top 8 Artists',
            'icon'         => 'mic',
            'source'       => 'lastfm',
            'data_key'     => 'top_artists',
            'data_var'     => 'artists',
            'default_view' => 'rolodex',
            'views'        => [
                'rolodex' => [
                    'partial'      => 'partials.profile.top-artists-rolodex',
                    'default_size' => 'M',
                    'sizes'        => [
                        'M' => ['w' => 5, 'h' => 8],
                        'L' => ['w' => 7, 'h' => 9],
                    ],
                ],
            ],
        ],
        'friends' => [
            'title'        => 'Top 8 Friends',
            'icon'         => 'users',
            'source'       => 'local',
            'data_key'     => null,
            'data_var'     => 'friendUsers',
            'default_view' => 'buddy-cards',
            'views'        => [
                'buddy-cards' => [
                    'partial'      => 'partials.profile.top-friends',
                    'default_size' => 'M',
                    'sizes'        => [
                        'S' => ['w' => 4, 'h' => 4],
                        'M' => ['w' => 4, 'h' => 6],
                        'L' => ['w' => 5, 'h' => 8],
                    ],
                ],
            ],
        ],
    ];

    /** Order here is the icon order. badge: which real count to show, if any. */
    public const FEATURE_ICONS = [
        'feed'     => ['label' => 'Feed',     'icon' => 'feed',  'route' => 'feed',                'badge' => null],
        'messages' => ['label' => 'Messages', 'icon' => 'chat',  'route' => 'conversations.index', 'badge' => 'unread_dms'],
        'friends'  => ['label' => 'Friends',  'icon' => 'users', 'route' => 'friends.index',       'badge' => 'pending_requests'],
        'tunes'    => ['label' => 'Tunes',    'icon' => 'music', 'route' => 'music',               'badge' => null],
    ];

    /** Array order is also the widget order in list view. */
    private const DEFAULT_WIDGETS = [
        ['id' => 'w-albums',  'type' => 'albums',  'view' => 'vinyl',       'x' => 5,  'y' => 0],
        ['id' => 'w-songs',   'type' => 'songs',   'view' => 'cassette',    'x' => 16, 'y' => 0],
        ['id' => 'w-artists', 'type' => 'artists', 'view' => 'rolodex',     'x' => 5,  'y' => 6],
        ['id' => 'w-friends', 'type' => 'friends', 'view' => 'buddy-cards', 'x' => 11, 'y' => 6],
    ];

    /** Default widgets with w/h filled in from each view's default size. */
    public static function defaultLayout(): array
    {
        return array_map(function (array $item) {
            $view = self::WIDGETS[$item['type']]['views'][$item['view']];

            return $item + $view['sizes'][$view['default_size']];
        }, self::DEFAULT_WIDGETS);
    }

    /**
     * A view may carry 'locked' => true (padlock in the picker, rejected on save).
     * Nothing is locked yet.
     */
    public static function isLocked(array $view): bool
    {
        return (bool) ($view['locked'] ?? false);
    }

    /** Grid position for the Nth icon (0-based), features first, then Spaces. */
    public static function iconSlot(int $index): array
    {
        return [
            'x' => intdiv($index, self::ICONS_PER_COLUMN) * self::ICON_SIZE['w'],
            'y' => ($index % self::ICONS_PER_COLUMN) * self::ICON_SIZE['h'],
        ];
    }
}
