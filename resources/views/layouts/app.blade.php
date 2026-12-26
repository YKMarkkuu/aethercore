@php
    // Shared by partials.window-frame and partials.taskbar.
    $routeName = request()->route()?->getName();
    $windowIcons = [
        'feed' => 'feed',
        'friends.index' => 'users',
        'conversations.index' => 'chat',
        'conversations.show' => 'chat',
        'spaces' => 'home',
        'spaces.show' => 'home',
        'spaces.channel' => 'home',
        'settings.index' => 'gear',
        'music' => 'music',
        'profile.index' => 'person',
        'profile.show' => 'person',
    ];
    $windowIcon = $windowIcons[$routeName] ?? 'desktop';
    // Inline @section('title', ...) values are already escaped, so output raw.
    $windowTitle = $routeName === 'profile.index'
        ? 'Profile'
        : trim($__env->yieldContent('title', 'AetherCore'));
    // The owner's explicitly closed profile window leaves a pure desktop home.
    $isDesktopOnly = $routeName === 'profile.index' && request()->query('window') === 'closed';
@endphp
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>AetherCore - @yield('title', 'Home')</title>
    <script>try{if(localStorage.getItem('desktop:maximized')==='1')document.documentElement.classList.add('win-maximized');}catch(e){}</script>

    <!-- CSS -->
    <link rel="stylesheet" href="{{ asset('css/base.css') }}">
    <link rel="stylesheet" href="{{ asset('css/motion.css') }}">
    <link rel="stylesheet" href="{{ asset('css/components.css') }}">
    <link rel="stylesheet" href="{{ asset('css/utilities.css') }}">
    <link rel="stylesheet" href="{{ asset('css/settings.css') }}">
    <link rel="stylesheet" href="{{ asset('css/desktop.css') }}">

    @if(Auth::check() && Auth::user()->theme && Auth::user()->theme !== 'aethercore')
        <link rel="stylesheet" id="themeStylesheet" href="{{ asset('css/themes/' . Auth::user()->theme . '.css') }}">
    @endif
</head>
<body>
    <div class="desktop-shell" id="desktopShell">
        <div class="desktop-surface">
            @yield('desktop')
            @unless($isDesktopOnly)
                @include('partials.window-frame')
            @endunless
        </div>

        @include('partials.taskbar')
        @include('partials.start-menu')

        {{-- Shared modals live at shell level, outside the window. --}}
        @include('partials.create-space-modal')
        @include('partials.report-modal')
        @include('partials.user-popover')
    </div>

    <script src="{{ asset('js/toast.js') }}"></script>
    <script src="{{ asset('js/ajax-forms.js') }}"></script>
    <script src="{{ asset('js/post-interactions.js') }}"></script>
    <script src="{{ asset('js/chat-thread.js') }}"></script>
    <script src="{{ asset('js/realtime-posts.js') }}"></script>
    @if($routeName === 'settings.index')
        <script src="{{ asset('js/settings-modal.js') }}"></script>
        <script src="{{ asset('js/settings-save.js') }}"></script>
    @endif
    <script src="{{ asset('js/report-modal.js') }}"></script>
    <script src="{{ asset('js/user-popover.js') }}"></script>
    <script src="{{ asset('js/presence.js') }}"></script>
    <script src="{{ asset('js/presence-friends.js') }}"></script>
    <script src="{{ asset('js/desktop-shell.js') }}"></script>
    <script>
        // ===== FLASH MESSAGE -> TOAST BRIDGE =====
        // Every back()->with('success'|'error', ...) becomes a visible toast.
        document.addEventListener('DOMContentLoaded', function () {
            @if (session('success'))
                window.Toast?.show(@json(session('success')), 'success');
            @endif
            @if (session('error'))
                window.Toast?.show(@json(session('error')), 'error');
            @endif
        });
    </script>
    @stack('scripts')
</body>
</html>
