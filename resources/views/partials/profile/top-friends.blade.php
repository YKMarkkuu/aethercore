<div class="desktop-top-friends-list" id="{{ $listId ?? 'topFriendsList' }}">
    @foreach($friendUsers as $index => $friend)
        <div class="desktop-top-friend" data-friend-id="{{ $friend->id }}">
                <span class="desktop-top-friend-rank">#{{ $index + 1 }}</span>
                <div class="desktop-top-friend-avatar">
                    @if($friend->profile && $friend->profile->avatar)
                        <img src="{{ asset('storage/' . $friend->profile->avatar) }}" alt="Avatar">
                    @else
                        {{ $friend->name[0] }}
                    @endif
                </div>
                <div class="desktop-top-friend-info">
                    <a href="{{ route('profile.show', $friend) }}" class="desktop-top-friend-name">
                        {{ $friend->display_name }}
                    </a>
                    <div class="friend-now-playing desktop-top-friend-now-playing">
                        <svg width="9" height="9" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                            <path d="M9 18V5l12-2v13"/>
                            <circle cx="6" cy="18" r="3"/>
                            <circle cx="18" cy="16" r="3"/>
                        </svg>
                        <span class="friend-now-playing-text"></span>
                    </div>
                </div>
        </div>
    @endforeach
</div>
<span class="desktop-top-friends-empty" id="{{ $emptyId ?? 'topFriendsEmpty' }}" style="{{ $friendUsers->count() ? 'display: none;' : '' }}">No top friends set yet</span>
