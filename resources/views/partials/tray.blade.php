{{-- Variables $unreadDms, $pendingRequests, $buddies come from the
     'partials.tray' view composer in AppServiceProvider. --}}
@php
    $trayUser = Auth::user();
    $notifTotal = ($unreadDms ?? 0) + ($pendingRequests ?? 0);
    $trayStatus = $trayUser->getEffectiveStatus();
@endphp
<div class="tray" role="group" aria-label="System tray">
    @if($trayUser->lastfm_username)
        <span class="tray-note" id="trayNowPlaying" data-url="{{ route('now-playing', $trayUser) }}"
              title="Nothing playing" role="img" aria-label="Nothing playing">
            @include('partials.icon', ['type' => 'music', 'size' => 15])
        </span>
    @endif

    {{-- Buddy List --}}
    <div class="tray-item">
        <button type="button" class="tray-btn" data-popup-toggle="buddyFlyout"
                aria-haspopup="true" aria-expanded="false" aria-controls="buddyFlyout" title="Buddy List" aria-label="Buddy List">
            @include('partials.icon', ['type' => 'users', 'size' => 15])
        </button>
        <div class="flyout hidden" id="buddyFlyout" data-popup role="dialog" aria-label="Buddy List">
            <div class="flyout-title">Buddy List</div>
            <div id="buddyList">
                @forelse($buddies ?? [] as $friend)
                    @php
                        $viewerIsSelf = $trayUser->id === $friend->id;
                        $viewerIsFriend = $trayUser->isFriendWith($friend->id);
                        $statusPermission = $friend->profile->show_status_to ?? 'everyone';
                        $showRealStatus = match ($statusPermission) {
                            'everyone' => true,
                            'friends' => $viewerIsSelf || $viewerIsFriend,
                            'nobody' => $viewerIsSelf,
                            default => true,
                        };
                        $displayStatus = $showRealStatus ? $friend->getEffectiveStatus() : 'offline';
                        $displayStatusLabel = match ($displayStatus) {
                            'online' => 'Online',
                            'idle' => 'Idle',
                            'dnd' => 'Do Not Disturb',
                            default => 'Offline',
                        };
                        $displayStatusColor = match ($displayStatus) {
                            'online' => 'var(--status-online-indicator)',
                            'idle' => 'var(--status-idle-indicator)',
                            'dnd' => 'var(--status-dnd-indicator)',
                            default => 'var(--status-offline-indicator)',
                        };
                    @endphp
                    <a href="{{ route('conversations.start', $friend->id) }}" class="friend-item"
                       data-friend-id="{{ $friend->id }}" data-status="{{ $displayStatus }}">
                        <div class="friend-avatar" style="position: relative;">
                            @if($friend->profile && $friend->profile->avatar)
                                <img src="{{ asset('storage/' . $friend->profile->avatar) }}" alt="" style="width: 28px; height: 28px; border-radius: 50%; object-fit: cover;">
                            @else
                                {{ $friend->name[0] }}
                            @endif
                            <span class="status-dot {{ $displayStatus }}"></span>
                        </div>
                        <div class="friend-info">
                            <div class="friend-name">{{ $friend->display_name }}</div>
                            <div class="friend-status" style="color: {{ $displayStatusColor }};">{{ $displayStatusLabel }}</div>
                            <div class="friend-now-playing" style="display: none; font-size: 0.55rem; color: var(--accent-text); white-space: nowrap; overflow: hidden; text-overflow: ellipsis; align-items: center; gap: 0.2rem;">
                                @include('partials.icon', ['type' => 'music', 'size' => 9])
                                <span class="friend-now-playing-text"></span>
                            </div>
                        </div>
                    </a>
                @empty
                    <p class="flyout-empty">No friends yet. Use Find People in the Start menu.</p>
                @endforelse
            </div>
        </div>
    </div>

    {{-- Presence. IDs below are updated by presence.js (applyOwnStatus). --}}
    <div class="tray-item">
        <button type="button" class="tray-btn" data-popup-toggle="statusMenu"
                aria-haspopup="true" aria-expanded="false" aria-controls="statusMenu" title="Set status" aria-label="Set status">
            <span id="popupSetStatusIcon" class="popup-action-icon status-icon-{{ $trayStatus }}">
                <svg viewBox="0 0 24 24" width="14" height="14" aria-hidden="true"><circle cx="12" cy="12" r="7" fill="currentColor"/></svg>
            </span>
        </button>
        <div class="flyout hidden" id="statusMenu" data-popup role="menu" aria-label="Set status" style="width: 200px;">
            <div class="flyout-title">Set Status</div>
            @foreach(['online' => 'Online', 'idle' => 'Idle', 'dnd' => 'Do Not Disturb', 'offline' => 'Offline'] as $statusKey => $statusLabel)
                <button type="button" class="status-option" role="menuitem" data-set-status="{{ $statusKey }}">
                    <span class="popup-action-icon status-icon-{{ $statusKey }}"><svg viewBox="0 0 24 24" width="16" height="16" aria-hidden="true"><circle cx="12" cy="12" r="7" fill="currentColor"/></svg></span>{{ $statusLabel }}
                </button>
            @endforeach
        </div>
    </div>

    {{-- Notifications: counts as of this page load (no live endpoint yet). --}}
    <div class="tray-item">
        <button type="button" class="tray-btn" data-popup-toggle="notifFlyout" data-notif-count="{{ $notifTotal }}"
                aria-haspopup="true" aria-expanded="false" aria-controls="notifFlyout"
                title="Notifications" aria-label="Notifications, {{ $notifTotal }} new">
            @include('partials.icon', ['type' => 'bell', 'size' => 15])
            @if($notifTotal > 0)
                <span class="tray-badge">{{ $notifTotal > 99 ? '99+' : $notifTotal }}</span>
            @endif
        </button>
        <div class="flyout hidden" id="notifFlyout" data-popup role="dialog" aria-label="Notifications">
            <div class="flyout-title">Notifications</div>
            @if($notifTotal === 0)
                <p class="flyout-empty">Nothing new.</p>
            @endif
            @if(($unreadDms ?? 0) > 0)
                <a href="{{ route('conversations.index') }}" class="flyout-link">
                    <span>Unread messages</span><span class="flyout-count">{{ $unreadDms }}</span>
                </a>
            @endif
            @if(($pendingRequests ?? 0) > 0)
                <a href="{{ route('friends.index') }}" class="flyout-link">
                    <span>Friend requests</span><span class="flyout-count">{{ $pendingRequests }}</span>
                </a>
            @endif
        </div>
    </div>

    <time class="tray-clock" id="trayClock" aria-live="off"></time>
</div>
