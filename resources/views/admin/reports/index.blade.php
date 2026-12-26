@extends('layouts.admin')
@section('title', 'Reports')
@section('content')

<div style="display: flex; gap: 0.5rem; margin-bottom: 0.75rem;">
    @foreach(['pending' => 'Pending', 'actioned' => 'Actioned', 'dismissed' => 'Dismissed', 'all' => 'All'] as $key => $label)
        <a href="{{ route('admin.reports.index', array_merge(request()->only(['type', 'reason']), ['status' => $key])) }}"
           class="settings-btn {{ $status === $key ? 'settings-btn-danger' : '' }}"
           style="text-decoration: none;">{{ $label }}</a>
    @endforeach
</div>

<form method="GET" class="admin-filter-bar">
    <input type="hidden" name="status" value="{{ $status }}">
    <select name="type" class="settings-input" onchange="this.form.submit()">
        <option value="">All types</option>
        @foreach(['post' => 'Posts', 'comment' => 'Comments', 'message' => 'Messages', 'space_message' => 'Space Messages', 'user' => 'Users', 'desktop' => 'Desktops'] as $key => $label)
            <option value="{{ $key }}" @selected($type === $key)>{{ $label }}</option>
        @endforeach
    </select>
    <select name="reason" class="settings-input" onchange="this.form.submit()">
        <option value="">All reasons</option>
        @foreach(\App\Models\Report::REASONS as $r)
            <option value="{{ $r }}" @selected($reason === $r)>{{ ucfirst(str_replace('_', ' ', $r)) }}</option>
        @endforeach
    </select>
    @if($type || $reason)
        <a href="{{ route('admin.reports.index', ['status' => $status]) }}" class="settings-btn" style="font-size: 0.75rem;">Clear filters</a>
    @endif
</form>

<div class="xp-panel">
    <div class="xp-panel-header">Reports ({{ $reports->total() }})</div>
    <div class="xp-panel-body">
        @forelse($reports as $report)
            <div style="border-bottom: 1px solid #e0dcd0; padding: 0.6rem 0.3rem;">
                <div style="display: flex; justify-content: space-between; font-size: 0.75rem; color: #6a6a6a; flex-wrap: wrap; gap: 0.3rem;">
                    <span>
                        <strong style="color: #1e1e1e;">{{ $report->reportable_type === \App\Models\Profile::class ? 'Desktop' : class_basename($report->reportable_type) }}</strong>
                        reported by
                        @if($report->reporter)
                            <a href="{{ route('profile.show', $report->reporter) }}">{{ $report->reporter->display_name }}</a>
                        @else
                            <em>a deleted account</em>
                        @endif
                        — <span style="text-transform: capitalize;">{{ str_replace('_', ' ', $report->reason) }}</span>
                    </span>
                    <span>{{ $report->created_at->diffForHumans() }}</span>
                </div>

                @if($report->details)
                    <div style="font-size: 0.75rem; color: #1e1e1e; margin-top: 0.2rem;">&ldquo;{{ $report->details }}&rdquo;</div>
                @endif

                <div style="font-size: 0.75rem; background: #f8f5ec; border: 1px solid #d0c8c0; border-radius: 4px; padding: 0.4rem 0.6rem; margin-top: 0.4rem;">
                    @if($report->reportable)
                        @if($report->reportable_type === \App\Models\User::class)
                            <a href="{{ route('profile.show', $report->reportable) }}">{{ $report->reportable->display_name }}</a>
                            (@ {{ $report->reportable->username }})
                        @elseif($report->reportable_type === \App\Models\Profile::class)
                            @if($report->reportable->user)
                                Desktop for <a href="{{ route('profile.show', $report->reportable->user) }}">{{ $report->reportable->user->display_name }}</a>
                                — Wallpaper: {{ $report->reportable->wallpaper_type ? ucfirst($report->reportable->wallpaper_type) : 'Default' }}
                            @else
                                <em>This profile no longer exists.</em>
                            @endif
                        @else
                            {{ \Illuminate\Support\Str::limit(strip_tags($report->reportable->content ?? ''), 200) }}
                        @endif
                    @else
                        <em style="color: #9a9488;">This content no longer exists.</em>
                    @endif
                </div>

                @if($report->status === 'pending')
                    <div style="display: flex; gap: 0.4rem; margin-top: 0.5rem; flex-wrap: wrap;">
                        <form action="{{ route('admin.reports.dismiss', $report) }}" method="POST">
                            @csrf
                            <button type="submit" class="settings-btn" style="font-size: 0.7rem;">Dismiss</button>
                        </form>

                        @if($report->reportable_type !== \App\Models\User::class && $report->reportable_type !== \App\Models\Profile::class)
                            <form action="{{ route('admin.reports.delete-content', $report) }}" method="POST" data-confirm="Delete this content?" data-confirm-danger="true" data-confirm-title="Delete Content">
                                @csrf
                                <button type="submit" class="settings-btn settings-btn-danger" style="font-size: 0.7rem;">Delete Content</button>
                            </form>
                        @endif
                        @if($report->reportable_type === \App\Models\Profile::class)
                            <form action="{{ route('admin.reports.remove-wallpaper', $report) }}" method="POST" data-confirm="Remove this user's desktop wallpaper?" data-confirm-danger="true" data-confirm-title="Remove Wallpaper">
                                @csrf
                                <button type="submit" class="settings-btn settings-btn-danger" style="font-size: 0.7rem;">Remove Wallpaper</button>
                            </form>
                        @endif

                        @php
                            $targetUser = $report->reportable_type === \App\Models\User::class
                                ? $report->reportable
                                : ($report->reportable->user ?? null);
                        @endphp
                        @if($targetUser)
                            <a href="{{ route('admin.users.index', ['search' => $targetUser->username]) }}" class="settings-btn" style="font-size: 0.7rem; text-decoration: none;">Review User →</a>
                        @endif
                    </div>
                @else
                    <div style="font-size: 0.65rem; color: #6a6a6a; margin-top: 0.4rem;">
                        {{ ucfirst($report->status) }} by {{ $report->reviewer->display_name ?? 'system' }} {{ $report->reviewed_at?->diffForHumans() }}
                    </div>
                    @if($report->reportable_type === \App\Models\Profile::class && $report->status === 'actioned')
                        <div style="font-size: 0.65rem; color: #6a6a6a;">Action: desktop wallpaper removed; uploaded files are retained privately.</div>
                    @endif
                @endif
            </div>
        @empty
            <p style="font-size: 0.8rem; color: #6a6a6a; text-align: center; padding: 1rem 0;">No reports here.</p>
        @endforelse
    </div>
</div>

<div style="margin-top: 1rem;">{{ $reports->links() }}</div>

@endsection