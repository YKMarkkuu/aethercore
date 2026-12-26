{{-- $mySpaces comes from the 'partials.start-menu' view composer. --}}
@php $startUser = Auth::user(); @endphp
<nav class="start-menu hidden" id="startMenu" data-popup aria-label="Start menu">
    <a href="{{ route('profile.show', $startUser) }}" class="start-header">
        <div class="start-avatar">
            @if($startUser->getAvatarUrl())
                <img src="{{ $startUser->getAvatarUrl() }}" alt="">
            @else
                {{ $startUser->name[0] ?? '?' }}
            @endif
        </div>
        <div>
            <div class="start-name">{{ $startUser->display_name }}</div>
            {{-- presence.js keeps #popupStatusDot / #popupStatusLabel in sync. Do NOT add the class mini-profile-status here: presence.js overwrites its textContent. --}}
            <div class="start-status">
                <span class="status-dot-mini status-dot-{{ $startUser->getEffectiveStatus() }}" id="popupStatusDot"></span>
                <span id="popupStatusLabel">{{ $startUser->getStatusLabel() }}</span>
            </div>
        </div>
    </a>

    <div class="start-list">
        <a href="{{ route('profile.index') }}" class="start-item">@include('partials.icon', ['type' => 'desktop', 'size' => 16]) Home</a>
        @if(request()->routeIs('profile.index'))
            <button type="button" class="start-item" data-desktop-customize-open>@include('partials.icon', ['type' => 'gear', 'size' => 16]) Customize</button>
        @endif
        <a href="{{ route('profile.show', $startUser) }}" class="start-item">@include('partials.icon', ['type' => 'person', 'size' => 16]) My Profile</a>
        <a href="{{ route('feed') }}" class="start-item">@include('partials.icon', ['type' => 'feed', 'size' => 16]) Feed</a>
        <a href="{{ route('conversations.index') }}" class="start-item">@include('partials.icon', ['type' => 'chat', 'size' => 16]) Messages</a>
        <a href="{{ route('friends.index') }}" class="start-item">@include('partials.icon', ['type' => 'users', 'size' => 16]) Friends</a>
        <a href="{{ route('friends.index', ['focus' => 'search']) }}" class="start-item">@include('partials.icon', ['type' => 'search', 'size' => 16]) Find People</a>

        <button type="button" class="start-item" data-collapse-toggle="startSpaces" aria-expanded="false" aria-controls="startSpaces">
            @include('partials.icon', ['type' => 'home', 'size' => 16]) Your Spaces
        </button>
        <div class="start-sub hidden" id="startSpaces">
            @forelse($mySpaces ?? [] as $mySpace)
                <a href="{{ route('spaces.show', $mySpace) }}" class="start-item">{{ $mySpace->name }}</a>
            @empty
                <span class="flyout-empty">You haven't joined any Spaces yet.</span>
            @endforelse
            <button type="button" class="start-item" data-open-modal="createSpaceModal">Create Space&hellip;</button>
        </div>

        <a href="{{ route('music') }}" class="start-item">@include('partials.icon', ['type' => 'music', 'size' => 16]) AetherTunes</a>
        <hr class="start-sep">
        <a href="{{ route('settings.index') }}" class="start-item">@include('partials.icon', ['type' => 'gear', 'size' => 16]) Settings</a>
        @if($startUser->isAdmin())
            <a href="{{ route('admin.dashboard') }}" class="start-item">@include('partials.icon', ['type' => 'shield', 'size' => 16]) Admin</a>
        @endif
    </div>

    <div class="start-footer">
        <form method="POST" action="{{ route('logout') }}" data-no-ajax>
            @csrf
            <button type="submit" class="start-item">@include('partials.icon', ['type' => 'logout', 'size' => 16]) Log Out</button>
        </form>
    </div>
</nav>
