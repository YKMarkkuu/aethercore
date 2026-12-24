{{-- Expects $icons and $widgets from App\Services\DesktopData. --}}
<div data-desktop-root data-desktop-view="desktop">
    @include('partials.desktop.view-toggle')

    <div class="desktop-grid">
        @include('partials.desktop.list-view', ['icons' => $icons, 'widgets' => $widgets])
    </div>
</div>

@include('partials.desktop.view-toggle-script')

@push('scripts')
<script src="{{ asset('js/desktop-widgets.js') }}"></script>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        window.PresenceFriends.init('desktopFriendsList', { reorder: false, intervalMs: 20000 });
    });
</script>
@endpush
