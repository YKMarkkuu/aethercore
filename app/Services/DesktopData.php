<?php

namespace App\Services;

use App\Http\Controllers\ProfileController;
use App\Models\User;

/** Desktop icons and widgets for one user. Used by /profile and your own /profile/{id}. */
class DesktopData
{
    /** Cache-only reads (7 day copy): first paint never calls Last.fm. */
    private const CACHED = [
        'artists' => 'getStaleTopArtists',
        'songs'   => 'getStaleTopTracks',
        'albums'  => 'getStaleTopAlbums',
    ];

    /** May call the API: only used by the deferred fragment route. */
    private const FRESH = [
        'artists' => 'getTopArtists',
        'songs'   => 'getTopTracks',
        'albums'  => 'getTopAlbums',
    ];

    public function __construct(private LastfmService $lastfm)
    {
    }

    /** View data for partials.desktop.surface. Never calls Last.fm. */
    public function for(User $user): array
    {
        $user->loadMissing('profile');
        $profile = $user->profile;
        $availableIcons = $this->availableIcons($user);
        $layout = $profile->desktop_layout;
        $hasSavedLayout = is_array($layout) && $layout !== [];
        $layout = $hasSavedLayout
            ? $layout
            : [
                'widgets' => DesktopRegistry::defaultLayout(),
                'icons' => null,
                'hidden_icons' => [],
            ];

        return [
            'widgets' => array_map(
                fn (array $item) => $this->widgetData($item, $user),
                $layout['widgets']
            ),
            'icons' => $this->icons($availableIcons, $layout['icons'], $layout['hidden_icons']),
            'available_icons' => array_values($availableIcons),
            'hidden_icons' => $layout['hidden_icons'],
            'wallpaper' => [
                'type' => $profile->wallpaper_type,
                'value' => $profile->wallpaper_value,
                'mode' => $profile->wallpaper_mode,
            ],
        ];
    }

    /** Fresh data for one Last.fm widget (may call the API). Empty = nothing new. */
    public function fresh(string $type, User $user): array
    {
        if (! $user->lastfm_username) {
            return [];
        }

        try {
            return (array) $this->lastfm->{self::FRESH[$type]}($user->lastfm_username, 8, $this->period($user));
        } catch (\Throwable $e) {
            report($e);

            return [];
        }
    }

    /** One layout item merged with its registry definition and data. */
    private function widgetData(array $item, User $user): array
    {
        $definition = DesktopRegistry::WIDGETS[$item['type']];
        $deferred = $definition['source'] === 'lastfm' && (bool) $user->lastfm_username;

        if ($definition['source'] === 'local') {
            $data = $this->topFriends($user);
        } elseif ($deferred) {
            $data = $this->lastfm->{self::CACHED[$item['type']]}($user->lastfm_username, 8, $this->period($user)) ?? [];
        } else {
            $data = [];
        }

        return array_replace($item, [
            'title'    => $definition['title'],
            'icon'     => $definition['icon'],
            'partial'  => $definition['views'][$item['view']]['partial'],
            'data_var' => $definition['data_var'],
            'data'     => $data,
            'refresh'  => $deferred ? route('desktop.widget', $item['type']) : null,
        ]);
    }

    private function period(User $user): string
    {
        $period = $user->profile->stats_period ?? 'overall';

        return in_array($period, ProfileController::VALID_PERIODS, true) ? $period : 'overall';
    }

    /** Saved order, limited to people who are still friends. */
    private function topFriends(User $user)
    {
        $friendIds = $user->getFriends()->pluck('id')->all();
        $ids = array_values(array_intersect($user->profile->top_friends ?? [], $friendIds));
        $users = User::with('profile')->whereIn('id', $ids)->get()->keyBy('id');

        return collect($ids)->map(fn ($id) => $users->get($id))->filter()->values();
    }

    private function icons(array $available, ?array $savedIcons, array $hiddenIcons): array
    {
        if ($savedIcons === null) {
            $savedIcons = [];
            $defaultKeys = array_slice(
                array_keys($available),
                0,
                count(DesktopRegistry::FEATURE_ICONS) + DesktopRegistry::MAX_SPACE_ICONS
            );
            foreach ($defaultKeys as $key) {
                $savedIcons[] = [
                    'key' => $key,
                    'x' => $available[$key]['x'],
                    'y' => $available[$key]['y'],
                ];
            }
        }

        $hidden = array_fill_keys($hiddenIcons, true);
        $icons = [];
        foreach ($savedIcons as $savedIcon) {
            $key = $savedIcon['key'];
            if (! isset($available[$key]) || isset($hidden[$key])) {
                continue;
            }

            $icons[] = array_replace($available[$key], [
                'x' => $savedIcon['x'],
                'y' => $savedIcon['y'],
            ]);
        }

        return $icons;
    }

    /** @return array<string, array<string, mixed>> */
    private function availableIcons(User $user): array
    {
        $counts = [
            'unread_dms'       => $user->getUnreadMessagesCount(),
            'pending_requests' => $user->friendRequests()->count(),
        ];

        $icons = [];
        foreach (DesktopRegistry::FEATURE_ICONS as $key => $icon) {
            $icons[$key] = [
                'key'   => $key,
                'label' => $icon['label'],
                'icon'  => $icon['icon'],
                'url'   => route($icon['route']),
                'badge' => $icon['badge'] ? $counts[$icon['badge']] : null,
                'image' => null,
            ];
        }

        $spaces = $user->spaces()->orderBy('name')->get();
        foreach ($spaces as $space) {
            $key = 'space:' . $space->id;
            $icons[$key] = [
                'key'   => $key,
                'label' => $space->name,
                'icon'  => 'home',
                'url'   => route('spaces.show', $space),
                'badge' => null,
                'image' => $space->getIconUrl(),
            ];
        }

        foreach (array_keys($icons) as $index => $key) {
            $icons[$key] += DesktopRegistry::iconSlot($index);
        }

        return $icons;
    }
}
