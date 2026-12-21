{{-- Collapsible member list for the Space window (was partials.sidebar-right).
     Expects $space with members.user loaded. --}}
@php
    $membersByRole = $space->members->groupBy(function ($member) use ($space) {
        return $space->getUserRole($member->user_id)?->id;
    });
    $spaceRoles = $space->roles->sortByDesc('position');
@endphp
<aside class="space-members-panel" id="spaceMembersPanel" aria-label="Space members">
    <div class="space-members-head">
        <div class="space-members-header">Members &mdash; {{ $space->members->count() }}</div>
        <button type="button" class="space-members-toggle" id="spaceMembersToggle" aria-expanded="true" aria-controls="spaceMembersBody" title="Show or hide members" aria-label="Show or hide members">
            @include('partials.icon', ['type' => 'users', 'size' => 14])
        </button>
    </div>
    <div class="space-members-body" id="spaceMembersBody">
        @foreach($spaceRoles as $role)
            @php $roleMembers = $membersByRole->get($role->id, collect()); @endphp
            @if($roleMembers->isNotEmpty())
                <div class="space-member-group" style="margin-bottom: 0.45rem;">
                    <div class="space-member-group-header" style="display: flex; align-items: center; gap: 0.25rem; margin-bottom: 0.2rem; font-size: 0.6rem; text-transform: uppercase; color: var(--text-muted); font-weight: 700;">
                        <svg viewBox="0 0 24 24" width="8" height="8" aria-hidden="true">
                            <circle cx="12" cy="12" r="7" fill="{{ $role->color }}"/>
                        </svg>
                        {{ $role->is_owner ? 'Owner' : $role->name }} ({{ $roleMembers->count() }})
                    </div>
                    @foreach($roleMembers as $member)
                        @php
                            $viewerIsSelf = auth()->id() === $member->user_id;
                            $viewerIsFriend = auth()->user()->isFriendWith($member->user_id);
                            $statusPermission = $member->user->profile->show_status_to ?? 'everyone';
                            $showRealStatus = match ($statusPermission) {
                                'everyone' => true,
                                'friends' => $viewerIsSelf || $viewerIsFriend,
                                'nobody' => $viewerIsSelf,
                                default => true,
                            };
                            $displayStatus = $showRealStatus ? $member->user->getEffectiveStatus() : 'offline';
                        @endphp
                        <a href="{{ route('profile.show', $member->user) }}" class="space-member-item" data-space-member-row data-user-id="{{ $member->user->id }}" data-user-popover="{{ $member->user->id }}">
                            <div class="space-member-avatar" style="position: relative;">
                                @if($member->user->getAvatarUrl())
                                    <img src="{{ $member->user->getAvatarUrl() }}" alt="" style="width: 24px; height: 24px; border-radius: 50%; object-fit: cover;">
                                @else
                                    {{ $member->user->name[0] }}
                                @endif
                                <span class="status-dot {{ $displayStatus }}"></span>
                            </div>
                            <span class="space-member-name">{{ $member->user->display_name }}</span>
                            @if($space->isOwner($member->user_id))
                                <span class="space-member-owner-badge">Owner</span>
                            @endif
                        </a>
                    @endforeach
                </div>
            @endif
        @endforeach
    </div>
</aside>

@push('scripts')
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const panel = document.getElementById('spaceMembersPanel');
        const toggle = document.getElementById('spaceMembersToggle');
        if (!panel || !toggle) return;

        // Collapse state is remembered across Spaces.
        const KEY = 'space:members:collapsed';
        function setCollapsed(on) {
            panel.classList.toggle('is-collapsed', on);
            toggle.setAttribute('aria-expanded', String(!on));
        }
        try { setCollapsed(localStorage.getItem(KEY) === '1'); } catch (e) { /* ignore */ }
        toggle.addEventListener('click', function () {
            const on = !panel.classList.contains('is-collapsed');
            setCollapsed(on);
            try { localStorage.setItem(KEY, on ? '1' : '0'); } catch (e) { /* ignore */ }
        });

        // Live presence dots, only for rows currently on screen.
        const rows = Array.from(panel.querySelectorAll('.space-member-item[data-user-id]'));
        if (rows.length === 0) return;

        const validStatuses = ['online', 'idle', 'dnd', 'offline'];
        const endpoint = @json(url('/now-playing'));
        const visibleUserIds = new Set();
        const rowsByUserId = new Map(rows.map(row => [row.dataset.userId, row]));

        function fetchMemberStatus(userId) {
            const statusDot = rowsByUserId.get(userId)?.querySelector('.status-dot');
            if (!statusDot) return;

            fetch(endpoint + '/' + encodeURIComponent(userId), { headers: { 'Accept': 'application/json' } })
                .then(response => response.ok ? response.json() : Promise.reject())
                .then(data => {
                    const status = validStatuses.includes(data.status) ? data.status : 'offline';
                    statusDot.className = 'status-dot ' + status;
                })
                .catch(() => { /* try again on the next poll */ });
        }

        const observer = new IntersectionObserver(entries => {
            entries.forEach(entry => {
                const userId = entry.target.dataset.userId;
                if (entry.isIntersecting) {
                    visibleUserIds.add(userId);
                    fetchMemberStatus(userId);
                } else {
                    visibleUserIds.delete(userId);
                }
            });
        });
        rows.forEach(row => observer.observe(row));

        setInterval(() => { visibleUserIds.forEach(fetchMemberStatus); }, 15000);
    });
</script>
@endpush
