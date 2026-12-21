@extends('layouts.app')

@section('title', 'Music')
@section('content')
<div class="card">
    <div class="card-header" style="display: flex; align-items: center; gap: 0.4rem;">
        @include('partials.icon', ['type' => 'music', 'size' => 15])
        Your Library
    </div>
    <p style="color: var(--text-muted);">Your saved artists, albums, and playlists will appear here.</p>
    <div style="display: flex; gap: 1rem; flex-wrap: wrap; margin-top: 1rem;">
        @foreach([['mic', 'Artists'], ['disc', 'Albums'], ['list', 'Playlists']] as [$icon, $label])
            <div style="background: var(--surface-post); border: 1px solid var(--border-light); padding: 1.5rem; border-radius: 6px; flex: 1; min-width: 150px; text-align: center; color: var(--text-primary);">
                <div style="color: var(--text-muted);">@include('partials.icon', ['type' => $icon, 'size' => 28])</div>
                <div style="font-weight: 600; margin-top: 0.5rem;">0</div>
                <div style="color: var(--text-muted); font-size: 0.8rem;">{{ $label }}</div>
            </div>
        @endforeach
    </div>
</div>

<div class="card">
    <div class="card-header" style="display: flex; align-items: center; gap: 0.4rem;">
        @include('partials.icon', ['type' => 'flame', 'size' => 15])
        Top Tracks
    </div>
    <p style="color: var(--text-muted);">Connect your music service to see your top tracks!</p>
</div>
@endsection
