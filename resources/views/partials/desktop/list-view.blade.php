<div class="desktop-list-view">
    <section aria-label="Desktop icons">
        <ol class="desktop-list-icons">
            @foreach ($icons as $icon)
                <li>
                    <a href="{{ $icon['url'] }}" class="desktop-icon"
                       style="--desktop-x: {{ $icon['x'] }}; --desktop-y: {{ $icon['y'] }};">
                        @if (! empty($icon['image']))
                            <img class="desktop-icon-image" src="{{ $icon['image'] }}" alt="">
                        @elseif (str_starts_with($icon['key'], 'space:'))
                            <span class="desktop-icon-letter" aria-hidden="true">{{ mb_strtoupper(mb_substr($icon['label'], 0, 1)) }}</span>
                        @else
                            @include('partials.icon', ['type' => $icon['icon'], 'size' => 24])
                        @endif
                        <span class="desktop-icon-plate">{{ $icon['label'] }}</span>
                        @if (($icon['badge'] ?? null) > 0)
                            <span class="desktop-icon-badge" aria-label="{{ $icon['badge'] }} notifications">{{ $icon['badge'] }}</span>
                        @endif
                    </a>
                </li>
            @endforeach
        </ol>
    </section>

    <section class="desktop-list-widgets" aria-label="Desktop widgets">
        @foreach ($widgets as $widget)
            <article class="desktop-widget-frame"
                     style="--desktop-x: {{ $widget['x'] }}; --desktop-y: {{ $widget['y'] }}; --desktop-w: {{ $widget['w'] }}; --desktop-h: {{ $widget['h'] }};">
                <header class="desktop-widget-title">
                    @include('partials.icon', ['type' => $widget['icon'], 'size' => 16])
                    <span>{{ $widget['title'] }}</span>
                </header>
                <div class="desktop-widget-body" @if ($widget['refresh']) data-widget-refresh="{{ $widget['refresh'] }}" @endif>
                    @if ($widget['type'] === 'friends')
                        @include($widget['partial'], [$widget['data_var'] => $widget['data'], 'listId' => 'desktopFriendsList', 'emptyId' => 'desktopFriendsEmpty'])
                    @elseif (! empty($widget['data']))
                        @include($widget['partial'], [$widget['data_var'] => $widget['data']])
                    @elseif ($widget['refresh'])
                        <div class="desktop-skeleton" role="status" aria-label="Loading">
                            <span></span><span></span><span></span>
                        </div>
                    @else
                        <p class="desktop-widget-empty">Nothing to show yet</p>
                    @endif
                </div>
            </article>
        @endforeach
    </section>
</div>
