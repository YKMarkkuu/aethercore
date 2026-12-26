{{-- XP-style window around the current page. Uses $windowTitle, $windowIcon
     and $isDesktopOnly from layouts/app.blade.php. Do not give this element
     a persistent transform/filter: fixed-position modals inside it would
     anchor to the window (see desktop.css). --}}
<section class="win" id="appWindow" role="region" aria-label="{!! $windowTitle !!}"
         data-window-url="{{ request()->getRequestUri() }}"
         data-window-title="{!! $windowTitle !!}"
         data-home-url="{{ route('profile.index') }}"
         data-home-closed-url="{{ route('profile.index', ['window' => 'closed']) }}">
    <header class="win-titlebar">
        <div class="win-title">
            @include('partials.icon', ['type' => $windowIcon, 'size' => 14])
            <span>{!! $windowTitle !!}</span>
        </div>
        <div class="win-controls">
            @unless($isDesktopOnly)
                <button type="button" class="win-btn" data-win-action="minimize" aria-label="Minimize" title="Minimize">
                    @include('partials.icon', ['type' => 'minimize', 'size' => 12])
                </button>
            @endunless
            <button type="button" class="win-btn" data-win-action="maximize" aria-label="Maximize" title="Maximize" aria-pressed="false">
                <span data-icon-maximize style="display: inline-flex;">@include('partials.icon', ['type' => 'maximize', 'size' => 12])</span>
                <span data-icon-restore>@include('partials.icon', ['type' => 'restore', 'size' => 12])</span>
            </button>
            @unless($isDesktopOnly)
                <a href="{{ route('profile.index', ['window' => 'closed']) }}" class="win-btn win-btn-close" data-win-action="close" aria-label="Close" title="Close">
                    @include('partials.icon', ['type' => 'close', 'size' => 12])
                </a>
            @endunless
        </div>
    </header>
    <div class="win-body">
        <main class="main-content" id="windowContent">
            @yield('content')
        </main>
    </div>
</section>
