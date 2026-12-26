<div class="desktop-list-view">
    <section aria-label="Desktop icons">
        <ol class="desktop-list-icons">
            @foreach ($icons as $icon)
                @include('partials.desktop.icon', ['icon' => $icon])
            @endforeach
        </ol>
    </section>

    <section class="desktop-list-widgets" aria-label="Desktop widgets">
        @foreach ($widgets as $widget)
            @php
                $widgetViewDefinition = \App\Services\DesktopRegistry::WIDGETS[$widget['type']]['views'][$widget['view']];
            @endphp
            <article class="desktop-widget-frame"
                     data-desktop-item data-desktop-widget
                     data-widget-id="{{ $widget['id'] }}" data-widget-type="{{ $widget['type'] }}" data-widget-view="{{ $widget['view'] }}"
                 data-widget-sizes='@json($widgetViewDefinition['sizes'])'
                     data-desktop-x="{{ $widget['x'] }}" data-desktop-y="{{ $widget['y'] }}"
                     data-desktop-w="{{ $widget['w'] }}" data-desktop-h="{{ $widget['h'] }}"
                     tabindex="-1"
                     style="--desktop-x: {{ $widget['x'] }}; --desktop-y: {{ $widget['y'] }}; --desktop-w: {{ $widget['w'] }}; --desktop-h: {{ $widget['h'] }};">
                <header class="desktop-widget-title">
                    @include('partials.icon', ['type' => $widget['icon'], 'size' => 16])
                    <span>{{ $widget['title'] }}</span>
                    <span class="desktop-item-handle" aria-hidden="true">Move</span>
                    <button type="button" class="desktop-widget-remove" data-widget-remove aria-label="Remove {{ $widget['title'] }} widget">×</button>
                </header>
                <button type="button" class="desktop-widget-resize" data-widget-resize aria-label="Resize {{ $widget['title'] }} widget">
                    <span aria-hidden="true"></span>
                </button>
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
