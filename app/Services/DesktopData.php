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

        return [
            'widgets' => array_map(
                fn (array $item) => $this->widgetData($item, $user),
                DesktopRegistry::defaultLayout()
            ),
            'icons' => $this->icons($user),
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

        return $item + [
            'title'    => $definition['title'],
            'icon'     => $definition['icon'],
            'partial'  => $definition['views'][$item['view']]['partial'],
            'data_var' => $definition['data_var'],
            'data'     => $data,
            'refresh'  => $deferred ? route('desktop.widget', $item['type']) : null,
        ];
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

    private function icons(User $user): array
    {
        $counts = [
            'unread_dms'       => $user->getUnreadMessagesCount(),
            'pending_requests' => $user->friendRequests()->count(),
        ];

        $icons = [];
        foreach (DesktopRegistry::FEATURE_ICONS as $key => $icon) {
            $icons[] = [
                'key'   => $key,
                'label' => $icon['label'],
                'icon'  => $icon['icon'],
                'url'   => route($icon['route']),
                'badge' => $icon['badge'] ? $counts[$icon['badge']] : null,
                'image' => null,
            ];
        }

        $spaces = $user->spaces()->orderBy('name')->limit(DesktopRegistry::MAX_SPACE_ICONS)->get();
        foreach ($spaces as $space) {
            $icons[] = [
                'key'   => 'space:' . $space->id,
                'label' => $space->name,
                'icon'  => 'home',
                'url'   => route('spaces.show', $space),
                'badge' => null,
                'image' => $space->getIconUrl(),
            ];
        }

        foreach ($icons as $index => $icon) {
            $icons[$index] += DesktopRegistry::iconSlot($index);
        }

        return $icons;
    }
}
