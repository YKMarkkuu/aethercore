<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Models\Post;
use Illuminate\Http\Request;
use App\Http\Requests\ProfileUpdateRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Redirect;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Illuminate\Validation\Rule;

use App\Services\DesktopData;
use App\Services\LastfmService;
use Illuminate\Support\Facades\Cache;

class ProfileController extends Controller
{
    // ===== AETHERCORE CUSTOM METHODS =====

    /**
     * Valid Last.fm chart periods, used to guard against garbage query strings.
     */
    public const VALID_PERIODS = ['overall', '7day', '1month', '3month', '6month', '12month'];

    /**
     * Display the logged-in user's profile.
     */
    public function index()
    {
        $user = auth()->user();
        
        // Get all friend IDs (sent + received)
        $sentIds = DB::table('friendships')
            ->where('user_id', $user->id)
            ->where('status', 'accepted')
            ->pluck('friend_id')
            ->toArray();

        $receivedIds = DB::table('friendships')
            ->where('friend_id', $user->id)
            ->where('status', 'accepted')
            ->pluck('user_id')
            ->toArray();

        $friendIds = array_unique(array_merge($sentIds, $receivedIds));
        
        $authId = Auth::id();

        $feedPosts = Post::where(function ($q) use ($friendIds, $authId) {
                $q->whereIn('user_id', $friendIds)
                  ->orWhere('user_id', $authId)
                  ->orWhereHas('user.profile', function ($subQ) {
                      $subQ->where('visibility', 'public');
                  });
            })
            ->where(function ($q) use ($friendIds, $authId) {
                $q->whereDoesntHave('user.profile', function ($subQ) use ($friendIds, $authId) {
                    $subQ->where('visibility', 'private')
                         ->whereNotIn('user_id', array_merge($friendIds, [$authId]));
                });
            })
            ->orderBy('created_at', 'desc')
            ->limit(20)
            ->with('user')
            ->get();

        // ===== LAST.FM DATA =====
        // Period always comes from the profile owner's saved preference,
        // never a visitor's query string — see fetchLastFmData().
        $lastfmData = $this->fetchLastFmData($user);

        $user->lastfm_data = $lastfmData;

        // Friends available to pick for "Top 8 Friends" — this route is
        // always the owner viewing their own profile, so $friendIds here
        // is already the right list. Also reused as $friends for the
        // Posts panel's Share modal (see partials.share-modal).
        $availableFriends = User::whereIn('id', $friendIds)
            ->with('profile')
            ->get(['id', 'name', 'username']);
        $friends = $availableFriends;

        // Needed by partials.post-card for the Posts panel below —
        // without this, likes/comments/repost data isn't loaded and
        // that panel silently falls back to broken/empty state.
        $user->load(['posts.likes', 'posts.comments.user', 'posts.sharedPost.user', 'posts.sharedSpace.members']);

        return view('profile', compact('user', 'feedPosts', 'availableFriends', 'friends'));
    }

    /**
     * JSON payload for the Discord-style mini profile popover — used by
     * user-popover.js wherever a name/avatar is clicked instead of
     * navigating straight to the full profile.
     */
    public function popover(User $user)
    {
        $user->load('profile');
        $authUser = Auth::user();
        $isSelf = $authUser->id === $user->id;

        $isFriend = false;
        $requestSent = false;
        $requestReceived = false;
        $isBlocking = false;

        if (!$isSelf) {
            $isFriend = $authUser->isFriendWith($user->id);
            $requestSent = DB::table('friendships')
                ->where('user_id', $authUser->id)->where('friend_id', $user->id)
                ->where('status', 'pending')->exists();
            $requestReceived = DB::table('friendships')
                ->where('user_id', $user->id)->where('friend_id', $authUser->id)
                ->where('status', 'pending')->exists();
            $isBlocking = $authUser->isBlocking($user->id);
        }

        $visibility = $user->profile->visibility ?? 'public';
        $canSeeFull = $isSelf || $isFriend || $visibility === 'public';
        $statusPermission = $user->profile->show_status_to ?? 'everyone';
        $showRealStatus = match ($statusPermission) {
            'everyone' => true,
            'friends' => $isSelf || $isFriend,
            'nobody' => $isSelf,
            default => true,
        };

        $payload = [
            'id' => $user->id,
            'display_name' => $user->display_name,
            'username' => $user->username ?? $user->name,
            'avatar_url' => $user->getAvatarUrl(),
            'banner_url' => $user->getBannerUrl(),
            'is_self' => $isSelf,
            'is_friend' => $isFriend,
            'request_sent' => $requestSent,
            'request_received' => $requestReceived,
            'is_blocking' => $isBlocking,
            'is_limited' => !$canSeeFull,
            'status' => $showRealStatus ? $user->getEffectiveStatus() : 'offline',
            'status_label' => $showRealStatus ? $user->getStatusLabel() : 'Offline',
        ];

        if ($canSeeFull) {
            $payload['bio'] = $user->profile->bio ?? null;
            $payload['status_message'] = $user->profile->status_message ?? null;
            $payload['profile_url'] = route('profile.show', $user);
        } else {
            $payload['bio'] = null;
            $payload['status_message'] = null;
            $payload['profile_url'] = null;
        }

        return response()->json($payload);
    }

    /** Render the authenticated user's profile over their desktop. */
    public function home(DesktopData $desktopData): View
    {
        $user = Auth::user();
        abort_unless($user instanceof User, 401);

        return $this->profilePage($user, $desktopData);
    }

    /** Display another user's profile; the owner's legacy URL redirects home. */
    public function show(User $user, DesktopData $desktopData): View|RedirectResponse
    {
        if (Auth::id() === $user->id) {
            return Redirect::route('profile.index');
        }

        return $this->profilePage($user, $desktopData);
    }

    private function profilePage(User $user, DesktopData $desktopData): View
    {
        // Also loads what partials.post-card needs for the Posts panel
        // below (likes/comments/repost data) — without this it silently
        // falls back to broken/empty state.
        $user->load(['profile', 'posts.likes', 'posts.comments.user', 'posts.sharedPost.user', 'posts.sharedSpace.members']);

        if (! Auth::user()->canViewProfileOf($user)) {
            return view('profile.private', compact('user'));
        }
        
        // Get the viewed user's friend IDs (NOT the logged-in user's) —
        // used for their Activity Feed panel below.
        $sentIds = DB::table('friendships')
            ->where('user_id', $user->id)
            ->where('status', 'accepted')
            ->pluck('friend_id')
            ->toArray();

        $receivedIds = DB::table('friendships')
            ->where('friend_id', $user->id)
            ->where('status', 'accepted')
            ->pluck('user_id')
            ->toArray();

        $friendIds = array_unique(array_merge($sentIds, $receivedIds));
        
        $feedPosts = Post::where('user_id', $user->id)
                ->orderBy('created_at', 'desc')
                ->limit(20)
                ->with('user')
                ->get();

        // Your own profile opens over your desktop, which loads these widgets
        // itself (cache-first), so don't block this page on Last.fm.
        $isSelf = auth()->id() === $user->id;
        $desktop = $isSelf ? $desktopData->for($user) : null;

        if (! $isSelf) {
            $user->lastfm_data = $this->fetchLastFmData($user);
        }

        // The owner edits their own profile details; visitors only see the profile.
        $availableFriends = auth()->id() === $user->id
            ? User::whereIn('id', $friendIds)->get(['id', 'name'])
            : collect();

        // IMPORTANT: this is the VISITOR'S own friends for the Share
        // modal's "send to a friend" list — you share posts with YOUR
        // friends, not the profile owner's, so this is intentionally a
        // separate query from $friendIds above (which belongs to $user).
        $authSentIds = DB::table('friendships')
            ->where('user_id', auth()->id())
            ->where('status', 'accepted')
            ->pluck('friend_id')
            ->toArray();
        $authReceivedIds = DB::table('friendships')
            ->where('friend_id', auth()->id())
            ->where('status', 'accepted')
            ->pluck('user_id')
            ->toArray();
        $friends = User::whereIn('id', array_unique(array_merge($authSentIds, $authReceivedIds)))
            ->get(['id', 'name']);
        
        return view('profile', compact('user', 'feedPosts', 'availableFriends', 'friends', 'desktop'));
    }

    /**
     * Let the profile OWNER change which Last.fm chart period shows on
     * their profile — this applies to everyone who views it, not just
     * the owner. The dropdown that posts here is only ever rendered in
     * the blade template for auth()->id() === $user->id, so a visitor
     * has no UI path to this route, but it's also behind the auth
     * middleware in routes/web.php as a second layer of protection.
     */
    public function updateStatsPeriod(Request $request)
    {
        $request->validate([
            'period' => 'required|string',
        ]);

        $period = in_array($request->period, self::VALID_PERIODS, true)
            ? $request->period
            : 'overall';

        $user = auth()->user();
        $profile = $user->profile;

        if (!$profile) {
            $profile = new \App\Models\Profile();
            $profile->user_id = $user->id;
        }

        $profile->stats_period = $period;
        $profile->save();

        return redirect()->back();
    }

    /**
     * Save the profile owner's chosen "Top 8 Friends". Only ever
     * reachable by the authenticated user for their OWN profile — the
     * picker only ever submits IDs from the auth user's own accepted
     * friends list, and we re-validate that server-side too so a
     * tampered request can't sneak in an arbitrary user ID.
     */
    public function updateTopFriends(Request $request)
    {
        $request->validate([
            'friends' => 'nullable|array|max:8',
            'friends.*' => 'integer',
        ]);

        $user = auth()->user();
        $selected = $request->input('friends', []);

        // Only allow IDs that are actually accepted friends of this user
        $sentIds = DB::table('friendships')
            ->where('user_id', $user->id)
            ->where('status', 'accepted')
            ->pluck('friend_id')
            ->toArray();

        $receivedIds = DB::table('friendships')
            ->where('friend_id', $user->id)
            ->where('status', 'accepted')
            ->pluck('user_id')
            ->toArray();

        $friendIds = array_unique(array_merge($sentIds, $receivedIds));

        $validSelected = array_values(array_intersect(
            array_unique(array_map('intval', $selected)),
            $friendIds
        ));

        $profile = $user->profile;
        if (!$profile) {
            $profile = new \App\Models\Profile();
            $profile->user_id = $user->id;
        }

        $profile->top_friends = $validSelected;
        $profile->save();

        if ($request->wantsJson()) {
            $selectedUsers = User::whereIn('id', $validSelected)
                ->with('profile')
                ->get()
                ->keyBy('id');

            $friends = collect($validSelected)
                ->map(fn ($friendId) => $selectedUsers->get($friendId))
                ->filter()
                ->map(fn (User $friend) => [
                    'id' => $friend->id,
                    'display_name' => $friend->display_name,
                    'username' => $friend->username ?? $friend->name,
                    'avatar_url' => $friend->getAvatarUrl(),
                    'profile_url' => route('profile.show', $friend),
                ])
                ->values();

            return response()->json([
                'success' => true,
                'message' => 'Top 8 Friends updated!',
                'friends' => $friends,
            ]);
        }

        return redirect()->back()->with('success', 'Top 8 Friends updated!');
    }

    /**
     * Fetch Last.fm data for a user.
     *
     * NOTE: LastfmService already fully normalizes each item (flattens
     * artist to a plain string, resolves the final 300x300 image URL,
     * falls back to album art for tracks without their own image, and
     * includes playcount). This method used to re-process that output
     * with its own duplicate extractImage()/artist-name logic, which
     * assumed the raw un-flattened Last.fm shape — e.g. doing
     * $album['artist']['name'] on a value that was already just a
     * string, which silently always fell through to 'Unknown Artist'.
     * We now just pass the service's output straight through.
     *
     * The period is read from $user->profile->stats_period — i.e. the
     * PROFILE OWNER'S saved choice — regardless of who is viewing the
     * page, so everyone sees the same window the owner picked.
     */
    protected function fetchLastFmData($user)
    {
        $period = $user->profile->stats_period ?? 'overall';
        if (!in_array($period, self::VALID_PERIODS, true)) {
            $period = 'overall';
        }

        $lastfmData = [
            'top_artists' => [],
            'top_songs' => [],
            'top_albums' => [],
            'now_playing' => null,
            'period' => $period,
        ];

        if (!$user->lastfm_username) {
            return $lastfmData;
        }

        $lastfm = new LastfmService();

        try {
            $artists = $lastfm->getTopArtists($user->lastfm_username, 8, $period);
            if (empty($artists)) {
                $artists = $lastfm->getStaleTopArtists($user->lastfm_username, 8, $period) ?? [];
            }
            $lastfmData['top_artists'] = array_slice((array) $artists, 0, 8);

            $tracks = $lastfm->getTopTracks($user->lastfm_username, 8, $period);
            if (empty($tracks)) {
                $tracks = $lastfm->getStaleTopTracks($user->lastfm_username, 8, $period) ?? [];
            }
            $lastfmData['top_songs'] = array_slice((array) $tracks, 0, 8);

            $albums = $lastfm->getTopAlbums($user->lastfm_username, 8, $period);
            if (empty($albums)) {
                $albums = $lastfm->getStaleTopAlbums($user->lastfm_username, 8, $period) ?? [];
            }
            $lastfmData['top_albums'] = array_slice((array) $albums, 0, 8);

            // Now playing is always "right now", so it isn't affected by period
            $nowPlaying = $lastfm->getNowPlaying($user->lastfm_username);
            if ($nowPlaying && !empty($nowPlaying['is_now_playing'])) {
                $lastfmData['now_playing'] = [
                    'name' => $nowPlaying['name'] ?? 'Unknown Track',
                    'artist' => $nowPlaying['artist'] ?? 'Unknown Artist',
                    'image' => $nowPlaying['image'] ?? null,
                ];
            }

        } catch (\Exception $e) {
            \Log::warning('Last.fm fetch failed for user: ' . ($user->lastfm_username ?? 'unknown'), [
                'error' => $e->getMessage(),
                'user_id' => $user->id,
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ]);

            $lastfmData['top_artists'] = $lastfm->getStaleTopArtists($user->lastfm_username, 8, $period) ?? [];
            $lastfmData['top_songs'] = $lastfm->getStaleTopTracks($user->lastfm_username, 8, $period) ?? [];
            $lastfmData['top_albums'] = $lastfm->getStaleTopAlbums($user->lastfm_username, 8, $period) ?? [];
        }

        return $lastfmData;
    }

    // ===== LARAVEL DEFAULT METHODS (from Breeze) - REDIRECTED =====
    
    public function edit(Request $request): RedirectResponse
    {
        return redirect()->route('profile.index');
    }

    public function update(ProfileUpdateRequest $request): RedirectResponse
    {
        $request->validate([
            'bio' => 'nullable|string|max:500',
            'display_name' => 'nullable|string|max:50',
            'location' => 'nullable|string|max:100',
        ]);

        $user = $request->user();
        
        if ($request->has('name')) {
            $user->name = $request->name;
        }
        
        if ($request->has('username') && $request->username !== $user->username) {
            $request->validate([
                'username' => ['required', 'string', 'max:255', 'unique:users', 'regex:/^[a-zA-Z0-9_]+$/'],
            ]);
            $user->username = $request->username;
        }

        if ($request->has('email') && $request->email !== $user->email) {
            $user->email = $request->email;
            $user->email_verified_at = null;
        }

        $user->save();

        if ($request->has('bio') || $request->has('display_name') || $request->has('location')) {
            $profile = $user->profile;
            if (!$profile) {
                $profile = new \App\Models\Profile();
                $profile->user_id = $user->id;
            }
            
            if ($request->has('bio')) {
                $profile->bio = $request->bio;
            }
            if ($request->has('display_name')) {
                $profile->display_name = $request->display_name;
            }
            if ($request->has('location')) {
                $profile->location = $request->location;
            }
            
            $profile->save();
        }

        return redirect()->route('profile.index')->with('status', 'Profile updated successfully!');
    }

    public function updateProfile(Request $request)
    {
        $request->validate([
            'name' => 'sometimes|required|string|max:255',
            'email' => ['sometimes', 'required', 'string', 'email', 'max:255', Rule::unique('users')->ignore(auth()->id())],
            'status_message' => 'nullable|string|max:100',
            'avatar' => 'nullable|file|mimes:jpg,jpeg,png,webp,gif|max:5120',
            'banner' => 'nullable|file|mimes:jpg,jpeg,png,webp,gif|max:8192',
            'display_name' => 'nullable|string|max:50',
            'bio' => 'nullable|string|max:500',
            'location' => 'nullable|string|max:100',
        ]);

        $user = auth()->user();
        if ($request->has('name')) {
            $user->name = $request->name;
        }

        if ($request->has('email') && $request->email !== $user->email) {
            $user->email = $request->email;
            $user->email_verified_at = null;
        }

        $user->save();

        $profile = $user->profile;
        
        if (!$profile) {
            $profile = new \App\Models\Profile();
            $profile->user_id = $user->id;
        }
        
        if ($request->has('display_name')) {
            $profile->display_name = $request->display_name;
        }
        
        if ($request->has('bio')) {
            $profile->bio = $request->bio;
        }
        
        if ($request->has('location')) {
            $profile->location = $request->location;
        }

        if ($request->has('status_message')) {
            $profile->status_message = $request->status_message;
        }
        
        if ($request->hasFile('avatar')) {
            $avatarPath = $request->file('avatar')->store('avatars', 'public');
            $profile->avatar = $avatarPath;
        }
        
        if ($request->hasFile('banner')) {
            $bannerPath = $request->file('banner')->store('banners', 'public');
            $profile->banner = $bannerPath;
        }
        
        $profile->save();

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'avatar_url' => $user->fresh()->getAvatarUrl(),
                'banner_url' => $user->fresh()->getBannerUrl(),
                'display_name' => $profile->display_name ?? $user->name,
                'bio' => $profile->bio,
            ]);
        }
        
        return redirect()->route('profile.index')->with('success', 'Profile updated successfully!');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $request->validateWithBag('userDeletion', [
            'password' => ['required', 'current_password'],
        ]);

        $user = $request->user();

        Auth::logout();

        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return Redirect::to('/');
    }

    /**
     * Polling endpoint for the sidebar's "Now Playing" widget. Any
     * authenticated user can check any user's now-playing status
     * (matches how Last.fm's own profile pages work — it's public info,
     * not a private one). Not cached, since the whole point is freshness;
     * poll interval on the client side (not this method) is what keeps
     * this from hammering Last.fm's API.
     */
    public function nowPlaying(User $user)
    {
        if (! Auth::user()->canViewProfileOf($user) || ! Auth::user()->canSeeStatusOf($user)) {
            return response()->json([
                'status' => 'offline',
                'status_label' => 'Offline',
                'status_color' => '#6b7280',
                'now_playing' => null,
            ]);
        }

        $payload = [
            'status' => $user->getEffectiveStatus(),
            'status_label' => $user->getStatusLabel(),
            'status_color' => $user->getStatusColor(),
        ];

        // Offline (whether from disconnecting or from "appear offline") means
        // no activity is shown either — consistent with what "offline" implies.
        if (!$user->lastfm_username || $payload['status'] === 'offline') {
            return response()->json($payload + ['now_playing' => null]);
        }

        $lastfm = new LastfmService();
        $nowPlaying = $lastfm->getNowPlaying($user->lastfm_username);

        if ($nowPlaying && !empty($nowPlaying['is_now_playing'])) {
            return response()->json($payload + [
                'now_playing' => [
                    'name' => $nowPlaying['name'] ?? 'Unknown Track',
                    'artist' => $nowPlaying['artist'] ?? 'Unknown Artist',
                    'image' => $nowPlaying['image'] ?? null,
                ],
            ]);
        }

        return response()->json($payload + ['now_playing' => null]);
    }

    public function nowPlayingBatch(Request $request)
    {
        $request->validate(['ids' => 'required|array|max:50', 'ids.*' => 'integer']);

        $authId = Auth::id();
        $sentIds = DB::table('friendships')->where('user_id', $authId)->where('status', 'accepted')->pluck('friend_id')->toArray();
        $receivedIds = DB::table('friendships')->where('friend_id', $authId)->where('status', 'accepted')->pluck('user_id')->toArray();
        $friendIds = array_unique(array_merge($sentIds, $receivedIds));

        $requestedIds = array_intersect(array_map('intval', $request->input('ids', [])), $friendIds);
        if (empty($requestedIds)) {
            return response()->json(['now_playing' => [], 'status' => []]);
        }

        $users = User::whereIn('id', $requestedIds)->get(['id', 'lastfm_username', 'status', 'last_seen_at', 'last_active_at']);

        $lastfm = new LastfmService();
        $nowPlayingResult = [];
        $statusResult = [];

        foreach ($users as $user) {
            if (! Auth::user()->canViewProfileOf($user) || ! Auth::user()->canSeeStatusOf($user)) {
                $statusResult[$user->id] = ['status' => 'offline', 'label' => 'Offline', 'color' => '#6b7280'];
                continue;
            }

            $effective = $user->getEffectiveStatus();
            $statusResult[$user->id] = [
                'status' => $effective,
                'label' => $user->getStatusLabel(),
                'color' => $user->getStatusColor(),
            ];

            // Same rule as nowPlaying() above — offline hides activity too.
            if (!$user->lastfm_username || $effective === 'offline') {
                continue;
            }

            $nowPlaying = $lastfm->getNowPlaying($user->lastfm_username);
            if ($nowPlaying && !empty($nowPlaying['is_now_playing'])) {
                $nowPlayingResult[$user->id] = [
                    'name' => $nowPlaying['name'] ?? 'Unknown Track',
                    'artist' => $nowPlaying['artist'] ?? 'Unknown Artist',
                ];
            }
        }

        return response()->json(['now_playing' => $nowPlayingResult, 'status' => $statusResult]);
    }
}