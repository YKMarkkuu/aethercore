<li>
    <a href="{{ $icon['url'] }}" class="desktop-icon"
       data-desktop-item data-desktop-icon data-icon-key="{{ $icon['key'] }}"
       data-desktop-x="{{ $icon['x'] }}" data-desktop-y="{{ $icon['y'] }}"
       data-desktop-w="{{ \App\Services\DesktopRegistry::ICON_SIZE['w'] }}"
       data-desktop-h="{{ \App\Services\DesktopRegistry::ICON_SIZE['h'] }}"
       style="--desktop-x: {{ $icon['x'] }}; --desktop-y: {{ $icon['y'] }};">
        <span class="desktop-item-handle" aria-hidden="true">Move</span>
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
