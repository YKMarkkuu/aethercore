@extends('layouts.app')

@section('title', $user->name . "'s Profile")
@if($desktop)
@section('desktop')
    @include('partials.desktop.surface', $desktop)
@endsection
@endif
@section('content')

@php
    use Illuminate\Support\Facades\DB;
    
    // Helper function to check if image is a placeholder
    if (!function_exists('isPlaceholderImage')) {
        function isPlaceholderImage($url) {
            if (empty($url)) return true;
            $placeholders = [
                '2a96cbd8b46e442fc41c2b86b821562f',
                'avatar_default', 
                'default_avatar', 
                'noimage',
                'placeholder'
            ];
            foreach ($placeholders as $placeholder) {
                if (strpos($url, $placeholder) !== false) return true;
            }
            return false;
        }
    }
    
    // Helper function to force 300x300 size on Last.fm images
    if (!function_exists('forceImageSize')) {
        function forceImageSize($url) {
            if (empty($url)) return null;
            // NOTE: real Last.fm CDN domain is "lastfm.freetls.fastly.net"
            // (no "-img" segment) — that typo previously made this check
            // never match, so images passed through at whatever size
            // Last.fm originally returned (34s/64s/174s/etc).
            if (strpos($url, 'lastfm.freetls.fastly.net/i/u/') !== false) {
                $url = preg_replace('/\/i\/u\/\d+s\//', '/i/u/300x300/', $url);
                $url = preg_replace('/\/i\/u\/\d+x\d+\//', '/i/u/300x300/', $url);
                return $url;
            }
            // Fallback: return the original URL untouched rather than
            // silently discarding a valid (but unmatched) image URL.
            return $url;
        }
    }
@endphp

<div class="xp-profile">

    <!-- ===== PROFILE HEADER ===== -->
    <div class="xp-profile-header">
        <div class="xp-profile-cover-wrapper" style="position: relative; overflow: visible !important; border-radius: 6px 6px 0 0; height: 180px;">

            <!-- Banner Container -->
            <div class="xp-profile-cover" id="bannerContainer" style="background: #1a1a2e; height: 180px; width: 100%; position: relative; overflow: hidden; border-radius: 6px 6px 0 0;">
                @if($user->getBannerUrl())
                    <img src="{{ $user->getBannerUrl() }}" 
                         id="bannerImage" 
                         alt="Banner" 
                         style="width: 100%; height: 100%; object-fit: cover; object-position: center center; position: absolute; top: 0; left: 0;"
                         draggable="false">
                @endif
            </div>

            <!-- Edit Banner Button -->
            @if(auth()->id() === $user->id)
                <div style="position: absolute; bottom: 12px; right: 16px; display: flex; gap: 0.5rem; z-index: 5;">
                    <button class="xp-edit-btn" onclick="document.getElementById('bannerInput').click()" style="display: flex; align-items: center; gap: 0.3rem; background: rgba(0,0,0,0.6); border: 1px solid rgba(255,255,255,0.2); color: white; padding: 4px 14px; border-radius: 4px; font-size: 0.7rem; cursor: pointer; font-family: inherit;">
                        <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M4 8h3l2-3h6l2 3h3a1 1 0 0 1 1 1v10a1 1 0 0 1-1 1H4a1 1 0 0 1-1-1V9a1 1 0 0 1 1-1z"/>
                            <circle cx="12" cy="14" r="3.5"/>
                        </svg>
                        Change Banner
                    </button>
                </div>
                <input type="file" id="bannerInput" accept="image/*" style="display: none;" onchange="openImageAdjustModal(this, 'banner')">
            @endif

            <!-- Avatar -->
            <div class="xp-profile-avatar" style="position: absolute; bottom: -40px; left: 30px; z-index: 10; width: 100px; height: 100px; border-radius: 50%; background: #f0edd8; border: 4px solid #ffffff; display: flex; align-items: center; justify-content: center; font-size: 2.5rem; font-weight: 700; color: #1a4a9e; box-shadow: 0 2px 8px rgba(0,0,0,0.15); overflow: hidden; flex-shrink: 0;">
                @if($user->getAvatarUrl())
                    <img src="{{ $user->getAvatarUrl() }}" alt="Avatar" id="profileAvatarImg" style="width: 100%; height: 100%; object-fit: cover;">
                @else
                    <span id="profileAvatarInitial">{{ $user->name[0] ?? '?' }}</span>
                @endif
            </div>

            <!-- Edit Avatar Button -->
            @if(auth()->id() === $user->id)
                <button onclick="document.getElementById('avatarInput').click()" style="position: absolute; bottom: -30px; left: 110px; z-index: 11; background: #6a6a6a; border: 2px solid #f0edd8; color: white; border-radius: 50%; width: 28px; height: 28px; cursor: pointer; display: flex; align-items: center; justify-content: center;">
                    <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M12 20h9"/>
                        <path d="M16.5 3.5a2.12 2.12 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/>
                    </svg>
                </button>
                <input type="file" id="avatarInput" accept="image/*" style="display: none;" onchange="openImageAdjustModal(this, 'avatar')">
            @endif
        </div>

        <!-- Spacer for avatar -->
        <div style="height: 40px;"></div>

        <!-- ===== PROFILE INFO ===== -->
        @php
            $viewerIsSelf = auth()->id() === $user->id;
            $viewerIsFriend = !$viewerIsSelf && auth()->user()->isFriendWith($user->id);
            $statusPermission = $user->profile->show_status_to ?? 'everyone';

            $showRealStatus = match ($statusPermission) {
                'everyone' => true,
                'friends' => $viewerIsSelf || $viewerIsFriend,
                'nobody' => $viewerIsSelf,
                default => true,
            };
            $displayStatus = $showRealStatus ? $user->getEffectiveStatus() : 'offline';
            $displayStatusLabel = match ($displayStatus) {
                'online' => 'Online',
                'idle' => 'Idle',
                'dnd' => 'Do Not Disturb',
                default => 'Offline',
            };
            $displayStatusColor = match ($displayStatus) {
                'online' => '#4ade80',
                'idle' => '#fbbf24',
                'dnd' => '#ef4444',
                default => '#6b7280',
            };
        @endphp
        <div class="xp-profile-info" style="padding: 0 1.5rem 0.5rem 1.5rem;">
            <div style="display: flex; align-items: center; gap: 0.75rem; flex-wrap: wrap;">
                <h1 class="xp-profile-name" id="displayNameDisplay" style="font-size: 1.5rem; font-weight: 700; margin: 0; color: #1e1e1e;">{{ $user->display_name }}</h1>
                @if(auth()->id() === $user->id)
                    <button class="xp-edit-btn" id="editProfileBtn" onclick="toggleEditMode(true)" style="font-size: 0.6rem; padding: 0.1rem 0.8rem;">Edit</button>
                @endif
            </div>
            <div class="xp-profile-username" style="font-size: 0.85rem; color: #6a6a6a; margin-top: -0.1rem;">@ {{ $user->username ?? $user->name }}</div>
            <div class="xp-profile-status" id="xpProfileStatus" style="color: {{ $displayStatusColor }};">
                {{ $displayStatusLabel }}
            </div>
            @if($user->profile->status_message ?? null)
                <div class="xp-profile-note" id="statusNoteDisplay">“{{ $user->profile->status_message }}”</div>
            @endif
            <div class="xp-profile-bio" id="bioDisplay" style="font-size: 0.9rem; color: #1e1e1e; margin-top: 0.4rem; line-height: 1.5;">{{ $user->profile->bio ?? '' }}</div>

            <!-- Location -->
            <div style="display: flex; gap: 1rem; flex-wrap: wrap; margin-top: 0.3rem; font-size: 0.75rem; color: #6a6a6a;">
                @if($user->profile && $user->profile->location)
                    <span style="display: flex; align-items: center; gap: 0.25rem;">
                        <svg width="11" height="11" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M12 22s7-6.5 7-12a7 7 0 1 0-14 0c0 5.5 7 12 7 12z"/>
                            <circle cx="12" cy="10" r="2.5"/>
                        </svg>
                        {{ $user->profile->location }}
                    </span>
                @endif
            </div>

            <!-- Friend Action Button -->
            <div class="xp-profile-actions" style="margin-top: 0.5rem;">
                @if(auth()->id() !== $user->id)
                    @php
                        $isFriend = DB::table('friendships')
                            ->where(function($query) use ($user) {
                                $query->where('user_id', auth()->id())
                                    ->where('friend_id', $user->id)
                                    ->where('status', 'accepted');
                            })
                            ->orWhere(function($query) use ($user) {
                                $query->where('user_id', $user->id)
                                    ->where('friend_id', auth()->id())
                                    ->where('status', 'accepted');
                            })
                            ->exists();

                        $isPending = DB::table('friendships')
                            ->where('user_id', auth()->id())
                            ->where('friend_id', $user->id)
                            ->where('status', 'pending')
                            ->exists();

                        $isRequested = DB::table('friendships')
                            ->where('user_id', $user->id)
                            ->where('friend_id', auth()->id())
                            ->where('status', 'pending')
                            ->exists();
                    @endphp

                    @if($isFriend)
                        <span class="xp-action-btn xp-action-btn-success">Friends</span>
                        <form action="{{ route('friends.reject', $user->id) }}" method="POST" style="display: inline;">
                            @csrf
                            <button type="submit" class="xp-action-btn xp-action-btn-danger">Unfriend</button>
                        </form>
                    @elseif($isPending)
                        <span class="xp-action-btn xp-action-btn-warning">Request Sent</span>
                        <form action="{{ route('friends.reject', $user->id) }}" method="POST" style="display: inline;">
                            @csrf
                            <button type="submit" class="xp-action-btn xp-action-btn-danger">Cancel</button>
                        </form>
                    @elseif($isRequested)
                        <form action="{{ route('friends.accept', $user->id) }}" method="POST" style="display: inline;">
                            @csrf
                            <button type="submit" class="xp-action-btn xp-action-btn-success">Accept Request</button>
                        </form>
                        <form action="{{ route('friends.reject', $user->id) }}" method="POST" style="display: inline;">
                            @csrf
                            <button type="submit" class="xp-action-btn xp-action-btn-danger">Decline</button>
                        </form>
                    @else
                        <form action="{{ route('friends.request', $user->id) }}" method="POST" style="display: inline;">
                            @csrf
                            <button type="submit" class="xp-action-btn xp-action-btn-primary">Add Friend</button>
                        </form>
                    @endif

                    @if(auth()->user()->isBlocking($user->id))
                        <form action="{{ route('users.unblock', $user->id) }}" method="POST" style="display:inline;">
                            @csrf @method('DELETE')
                            <button type="submit" class="xp-action-btn xp-action-btn-danger">Unblock</button>
                        </form>
                    @else
                        <form action="{{ route('users.block', $user->id) }}" method="POST" style="display:inline;" data-confirm="Block this user? This will also unfriend them." data-confirm-danger="true" data-confirm-title="Block User" data-confirm-ok="Block">
                            @csrf
                            <button type="submit" class="xp-action-btn xp-action-btn-danger">Block</button>
                        </form>
                    @endif

                    <button type="button" class="xp-action-btn xp-action-btn-danger" onclick="openReportModal('user', {{ $user->id }})">Report</button>
                    <button type="button" class="xp-action-btn xp-action-btn-danger" onclick="openReportModal('desktop', {{ $user->profile->id }})">Report Desktop</button>
                @endif
            </div>

            @if(auth()->id() === $user->id)
            {{-- Account-edit values belong to the signed-in user, never another profile owner. --}}
            <div id="editMode" style="display: none; margin-top: 0.5rem; border-top: 1px solid #d0c8c0; padding-top: 0.5rem;">
                <form action="{{ route('profile.update') }}" method="POST" id="editProfileForm">
                    @csrf
                    @method('PATCH')
                    <div style="margin-bottom: 0.5rem;">
                        <label style="font-size: 0.65rem; color: #6a6a6a; display: block;">Display Name</label>
                        <input type="text" name="display_name" value="{{ auth()->user()->profile->display_name ?? auth()->user()->name }}" class="settings-input" style="width: 100%;">
                    </div>
                    <div style="margin-bottom: 0.5rem;">
                        <label style="font-size: 0.65rem; color: #6a6a6a; display: block;">Status Note <span style="font-weight: 400; text-transform: none; letter-spacing: 0;">(shows under your online status, like an away message)</span></label>
                        <input type="text" name="status_message" value="{{ auth()->user()->profile->status_message ?? '' }}" maxlength="100" placeholder="What's on your mind?" class="settings-input" style="width: 100%;">
                    </div>
                    <div style="margin-bottom: 0.5rem;">
                        <label style="font-size: 0.65rem; color: #6a6a6a; display: block;">Bio</label>
                        <textarea name="bio" class="settings-input" rows="2" style="width: 100%;">{{ auth()->user()->profile->bio ?? '' }}</textarea>
                    </div>
                    <div style="margin-bottom: 0.5rem;">
                        <label style="font-size: 0.65rem; color: #6a6a6a; display: block;">Location</label>
                        <input type="text" name="location" value="{{ auth()->user()->profile->location ?? '' }}" class="settings-input" style="width: 100%;">
                    </div>
                    <button type="submit" class="settings-btn">Save Changes</button>
                    <button type="button" class="settings-btn" style="margin-left: 0.3rem; background: #d4d0c8;" onclick="toggleEditMode()">Cancel</button>
                </form>
            </div>
            @endif
        </div>
    </div>

    <!-- ===== STATS DIVIDER ===== -->
    <div class="xp-stats-divider">
        <div class="xp-stat-item">
            <span class="xp-stat-number">{{ $user->posts()->count() }}</span>
            <span class="xp-stat-label">Posts</span>
        </div>
        <div class="xp-stat-divider-line"></div>
        <div class="xp-stat-item">
            <span class="xp-stat-number">{{ $user->getFriends()->count() }}</span>
            <span class="xp-stat-label">Friends</span>
        </div>
        <div class="xp-stat-divider-line"></div>
        <div class="xp-stat-item">
            <span class="xp-stat-number">0</span>
            <span class="xp-stat-label">Artists</span>
        </div>
        <div class="xp-stat-divider-line"></div>
        <div class="xp-stat-item">
            <span class="xp-stat-number">0</span>
            <span class="xp-stat-label">Albums</span>
        </div>
        <div class="xp-stat-divider-line"></div>
        <div class="xp-stat-item">
            <span class="xp-stat-number">0</span>
            <span class="xp-stat-label">Playlists</span>
        </div>
    </div>

    <!-- ===== TWO-COLUMN LAYOUT ===== -->
    <div class="xp-profile-body">

        <!-- ===== LEFT COLUMN: About + Top 8 Music ===== -->
        <div class="xp-profile-left">
            <!-- About Panel -->
            <div class="xp-panel">
                <div class="xp-panel-header">About</div>
                <div class="xp-panel-body">
                    <div class="xp-info-row">
                        <span class="xp-info-label">Display Name</span>
                        <span class="xp-info-value">{{ $user->profile->display_name ?? $user->name }}</span>
                    </div>
                    <div class="xp-info-row">
                        <span class="xp-info-label">Username</span>
                        <span class="xp-info-value">@ {{ $user->username ?? $user->name }}</span>
                    </div>
                    <div class="xp-info-row">
                        <span class="xp-info-label">Joined</span>
                        <span class="xp-info-value">{{ $user->created_at->format('F Y') }}</span>
                    </div>
                    <div class="xp-info-row">
                        <span class="xp-info-label">Location</span>
                        <span class="xp-info-value">{{ $user->profile->location ?? 'Not set' }}</span>
                    </div>
                </div>
            </div>

            <!-- ===== TOP 8 PERIOD SELECTOR ===== -->
            <!-- Owner-controlled: applies to everyone viewing this profile -->
            <div class="xp-panel">
                <div class="xp-panel-body" style="padding: 0.3rem 0.4rem; display: flex; align-items: center; gap: 0.5rem;">
                    @php
                        $periods = [
                            'overall' => 'All Time',
                            '12month' => 'Last 365 Days',
                            '6month'  => 'Last 180 Days',
                            '3month'  => 'Last 90 Days',
                            '1month'  => 'Last 30 Days',
                            '7day'    => 'Last 7 Days',
                        ];
                        $currentPeriod = $user->profile->stats_period ?? 'overall';
                    @endphp
                    <span style="font-size: 0.6rem; color: #6a6a6a; white-space: nowrap;">Stats period:</span>
                    @if(auth()->id() === $user->id)
                        <form action="{{ route('profile.stats-period') }}" method="POST" style="flex: 1;">
                            @csrf
                            <select name="period" class="settings-input" style="font-size: 0.7rem;" onchange="this.form.submit()">
                                @foreach($periods as $value => $label)
                                    <option value="{{ $value }}" @selected($currentPeriod === $value)>{{ $label }}</option>
                                @endforeach
                            </select>
                        </form>
                    @else
                        <span style="font-size: 0.7rem; font-weight: 600; color: #1e1e1e;">{{ $periods[$currentPeriod] ?? 'All Time' }}</span>
                    @endif
                </div>
            </div>

            {{-- On your own profile these sit on the desktop behind this window. --}}
            @if(auth()->id() !== $user->id)
                @include('partials.profile.top-artists-rolodex', ['artists' => $user->lastfm_data['top_artists'] ?? []])

                @include('partials.profile.top-albums-vinyl', ['albums' => $user->lastfm_data['top_albums'] ?? []])

                @include('partials.profile.top-songs-cassette', ['songs' => $user->lastfm_data['top_songs'] ?? []])
            @endif
        </div>

        <!-- ===== RIGHT COLUMN: Top 8 Friends + Posts ===== -->
        <div class="xp-profile-right">
            <!-- Top 8 Friends -->
            <div class="xp-panel">
                <div class="xp-panel-header" style="display: flex; justify-content: space-between; align-items: center; font-size: 0.65rem; padding: 0.2rem 0.6rem;">
                    <span style="display: inline-flex; align-items: center; gap: 0.3rem;">@include('partials.icon', ['type' => 'users', 'size' => 12]) Top 8 Friends</span>
                    @if(auth()->id() === $user->id)
                        <button class="xp-edit-btn" onclick="toggleTopFriendsModal()" style="font-size: 0.5rem; padding: 0.05rem 0.5rem;">Edit</button>
                    @endif
                </div>
                <div class="xp-panel-body" style="padding: 0.3rem 0.4rem;">
                    @php
                        $topFriends = $user->profile->top_friends ?? [];
                        $friendUsers = collect();
                        if (!empty($topFriends)) {
                            $unordered = App\Models\User::whereIn('id', $topFriends)->with('profile')->get()->keyBy('id');
                            foreach ($topFriends as $fid) {
                                if ($unordered->has($fid)) {
                                    $friendUsers->push($unordered->get($fid));
                                }
                            }
                        }
                    @endphp
                    @include('partials.profile.top-friends', ['friendUsers' => $friendUsers])
                </div>
            </div>

            <!-- Posts -->
            <div class="xp-panel">
                <div class="xp-panel-header" style="font-size: 0.65rem; padding: 0.2rem 0.6rem;">Posts</div>
                <div class="xp-panel-body" style="padding: 0.3rem 0.4rem;">
                    @if(auth()->id() === $user->id)
                        <form action="{{ route('posts.store') }}" method="POST" style="margin-bottom: 0.3rem;" class="post-composer">
                            @csrf
                            <div class="post-format-toolbar">
                                <button type="button" data-wrap="**" title="Bold"><strong>B</strong></button>
                                <button type="button" data-wrap="*" title="Italic"><em>I</em></button>
                                <button type="button" data-wrap="~~" title="Strikethrough"><del>S</del></button>
                                <button type="button" data-wrap="`" title="Code">&lt;/&gt;</button>
                            </div>
                            <textarea name="content" class="settings-input" rows="2" maxlength="2000" placeholder="Share something..." style="resize: none; font-size: 0.75rem; padding: 0.3rem 0.5rem;"></textarea>
                            <button type="submit" class="settings-btn" style="margin-top: 0.2rem; font-size: 0.65rem; padding: 0.15rem 0.6rem;">Post</button>
                        </form>
                        <hr class="xp-divider" style="margin: 0.2rem 0;">
                    @endif

                    @forelse($user->posts->sortByDesc('created_at') as $post)
                        @include('partials.post-card', ['post' => $post])
                    @empty
                        <p style="font-size: 0.65rem; color: #6a6a6a; text-align: center; padding: 0.3rem 0;">No posts yet</p>
                    @endforelse
                </div>
            </div>
        </div>

    </div>

    @include('partials.share-modal', ['friends' => $friends])

    <!-- ===== EDIT TOP 8 FRIENDS MODAL ===== -->
    @if(auth()->id() === $user->id)
        <div class="settings-modal hidden" id="topFriendsModal">
            <div class="settings-modal-content" style="max-width: 640px; width: 94%; height: auto; max-height: 86vh;">
                <div class="settings-modal-header">
                    <h2>Edit Top 8 Friends</h2>
                    <button class="settings-modal-close" onclick="toggleTopFriendsModal()">✕</button>
                </div>
                <form action="{{ route('profile.top-friends') }}" method="POST" id="topFriendsForm" data-selected-ids="{{ json_encode($user->profile->top_friends ?? []) }}">
                    @csrf
                    @method('PATCH')
                    <div style="padding: 0.75rem 1rem; overflow-y: auto; max-height: 68vh;">
                        <div style="display: grid; grid-template-columns: repeat(auto-fit, minmax(min(100%, 230px), 1fr)); gap: 1rem;">
                            <section aria-labelledby="topFriendsBrowseHeading">
                                <div id="topFriendsBrowseHeading" style="font-weight: 700; font-size: 0.8rem; margin-bottom: 0.35rem;">Your friends</div>
                                <input type="search" id="topFriendsSearch" class="settings-input" placeholder="Search by name or username" aria-label="Search friends" style="width: 100%; margin-bottom: 0.4rem;">
                                <div id="topFriendsChoices" style="max-height: 290px; overflow-y: auto; border: 1px solid #b0a8a0; background: #fffdf5; padding: 0.2rem 0.4rem;">
                                    @forelse($availableFriends as $friend)
                                        <label class="top-friend-option" data-display-name="{{ $friend->display_name }}" data-username="{{ $friend->username ?? $friend->name }}" data-search="{{ strtolower($friend->display_name . ' ' . ($friend->username ?? $friend->name)) }}" style="display: flex; align-items: center; gap: 0.5rem; padding: 0.4rem 0.2rem; border-bottom: 1px solid #e0dcd0; font-size: 0.75rem; cursor: pointer;">
                                            <input type="checkbox" value="{{ $friend->id }}" class="top-friend-checkbox" @checked(in_array($friend->id, $user->profile->top_friends ?? []))>
                                            <span style="width: 28px; height: 28px; border-radius: 50%; background: linear-gradient(135deg, #3a7bd5, #1a4a9e); display: flex; align-items: center; justify-content: center; color: #fff; font-weight: 700; flex-shrink: 0; overflow: hidden;">
                                                @if($friend->profile?->avatar)
                                                    <img src="{{ asset('storage/' . $friend->profile->avatar) }}" alt="" style="width: 100%; height: 100%; object-fit: cover;">
                                                @else
                                                    {{ strtoupper(substr($friend->display_name, 0, 1)) }}
                                                @endif
                                            </span>
                                            <span style="min-width: 0;">
                                                <span style="display: block; font-weight: 600; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">{{ $friend->display_name }}</span>
                                                <span style="display: block; color: #6a6a6a; font-size: 0.65rem;">{{ '@' . ($friend->username ?? $friend->name) }}</span>
                                            </span>
                                        </label>
                                    @empty
                                        <p style="font-size: 0.75rem; color: #6a6a6a;">You don't have any friends yet to add here.</p>
                                    @endforelse
                                    <p id="topFriendsNoMatches" style="display: none; font-size: 0.75rem; color: #6a6a6a;">No matching friends.</p>
                                </div>
                            </section>
                            <section aria-labelledby="topFriendsSelectedHeading">
                                <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.35rem;">
                                    <div id="topFriendsSelectedHeading" style="font-weight: 700; font-size: 0.8rem;">Selected</div>
                                    <span id="topFriendsCount" style="font-size: 0.7rem; color: #6a6a6a;">0 / 8</span>
                                </div>
                                <p style="font-size: 0.68rem; color: #6a6a6a; margin: 0 0 0.4rem;">Use the arrows to set the order shown on your profile.</p>
                                <ol id="topFriendsSelectedList" style="list-style: none; margin: 0; padding: 0; max-height: 290px; overflow-y: auto;"></ol>
                                <div id="topFriendsSelectedInputs"></div>
                            </section>
                        </div>
                    </div>
                    <div style="padding: 0.6rem 1rem; border-top: 1px solid #b0a8a0; display: flex; justify-content: flex-end; gap: 0.5rem;">
                        <button type="button" class="settings-btn" onclick="toggleTopFriendsModal()">Cancel</button>
                        <button type="submit" class="settings-btn">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    @endif

</div>

<script>
    document.addEventListener('DOMContentLoaded', function () {
        window.PresenceFriends.init('topFriendsList', { reorder: false, intervalMs: 20000 });

        // ===== LIVE STATUS ON PROFILE HEADER =====
        const statusEl = document.getElementById('xpProfileStatus');
        if (!statusEl) return;

        const profileUserId = '{{ $user->id }}';
        const cached = window.PresenceCache.get('friend:' + profileUserId);
        if (cached && cached.label) {
            statusEl.textContent = cached.label;
            statusEl.style.color = cached.color;
        }

        function pollProfileStatus() {
            fetch('{{ route('now-playing', $user) }}', { headers: { 'Accept': 'application/json' } })
                .then(r => r.ok ? r.json() : Promise.reject())
                .then(data => {
                    if (data.status_label) {
                        statusEl.textContent = data.status_label;
                        statusEl.style.color = data.status_color;
                        window.PresenceCache.set('friend:' + profileUserId, {
                            status: data.status,
                            label: data.status_label,
                            color: data.status_color,
                        });
                    }
                })
                .catch(() => {});
        }

        pollProfileStatus();
        setInterval(pollProfileStatus, 15000);
    });
</script>

@push('scripts')
    <script src="{{ asset('js/profile-editor.js') }}"></script>
    <script src="{{ asset('js/top-friends-editor.js') }}"></script>
@endpush

@endsection