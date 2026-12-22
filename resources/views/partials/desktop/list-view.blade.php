<div class="desktop-list-view">
    <section aria-label="Desktop icons">
        <ol class="desktop-list-icons">
            @foreach ($icons as $icon)
                <li>
                    <a href="{{ $icon['url'] }}" class="desktop-icon">
                        @include('partials.icon', ['type' => $icon['icon'], 'size' => 24])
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
            <article class="desktop-widget-frame">
                <header class="desktop-widget-title">
                    @include('partials.icon', ['type' => $widget['icon'], 'size' => 16])
                    <span>{{ $widget['title'] }}</span>
                </header>
                <div class="desktop-widget-body">
                    @if (empty($widget['data']))
                        {{-- Empty data may be unsafe for widget partials; show a neutral placeholder. --}}
                        <p>Nothing to show yet</p>
                    @else
                        @include($widget['partial'], [$widget['data_var'] => $widget['data']])
                    @endif
                </div>
            </article>
        @endforeach
    </section>
</div>
