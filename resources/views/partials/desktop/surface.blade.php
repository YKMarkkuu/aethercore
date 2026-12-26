{{-- Expects $icons and $widgets from App\Services\DesktopData. --}}
@php
    $desktopEditorLayout = [
        'widgets' => array_map(
            fn (array $widget) => array_intersect_key($widget, array_flip(['id', 'type', 'view', 'x', 'y', 'w', 'h'])),
            $widgets
        ),
        'icons' => array_map(
            fn (array $icon) => ['key' => $icon['key'], 'x' => $icon['x'], 'y' => $icon['y']],
            $icons
        ),
        'hidden_icons' => $hidden_icons ?? [],
    ];
    $canCustomizeDesktop = request()->routeIs('profile.index');
    $showImageAdjust = $canCustomizeDesktop
        || (isset($user) && auth()->check() && auth()->id() === $user->id);
    $wallpaper = $wallpaper ?? ['type' => null, 'value' => null, 'mode' => null];
    $wallpaperType = $wallpaper['type'] ?? null;
    $wallpaperValue = $wallpaper['value'] ?? null;
    $wallpaperMode = $wallpaper['mode'] ?? 'fill';
    $wallpaperImage = $wallpaperType === 'upload'
        && is_string($wallpaperValue)
        && preg_match('#\Awallpapers/[0-9]+/[A-Za-z0-9_-]+\.(?:jpe?g|png|webp|gif)\z#', $wallpaperValue)
        && \Illuminate\Support\Facades\Storage::disk('public')->exists($wallpaperValue)
            ? \Illuminate\Support\Facades\Storage::disk('public')->url($wallpaperValue)
            : null;
@endphp
<div data-desktop-root data-desktop-view="desktop"
     data-desktop-can-customize="{{ $canCustomizeDesktop ? 'true' : 'false' }}"
     data-desktop-layout='@json($desktopEditorLayout, JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_HEX_TAG)'
     data-desktop-columns="{{ \App\Services\DesktopRegistry::GRID['columns'] }}"
     data-desktop-rows="{{ \App\Services\DesktopRegistry::GRID['rows'] }}"
     data-desktop-row-height="{{ \App\Services\DesktopRegistry::GRID['min_row_px'] }}"
     data-desktop-icon-width="{{ \App\Services\DesktopRegistry::ICON_SIZE['w'] }}"
     data-desktop-icon-height="{{ \App\Services\DesktopRegistry::ICON_SIZE['h'] }}"
     data-desktop-save-url="{{ route('profile.desktop.update') }}"
     data-desktop-storage-base="{{ asset('storage') }}"
     data-desktop-wallpaper-available="{{ $wallpaperImage ? 'true' : 'false' }}">
    <div class="desktop-wallpaper"
         data-desktop-wallpaper
         data-wallpaper-type="{{ $wallpaperType ?? 'default' }}"
         data-wallpaper-value="{{ $wallpaperValue ?? '' }}"
         data-wallpaper-mode="{{ $wallpaperMode }}"
         @if($wallpaperImage) style="background-image: url('{{ $wallpaperImage }}')" @endif
         aria-hidden="true"></div>
    @include('partials.desktop.view-toggle')

    <div class="desktop-grid">
        @include('partials.desktop.list-view', ['icons' => $icons, 'widgets' => $widgets])
        <div class="desktop-drag-ghost hidden" data-desktop-drag-ghost aria-hidden="true"></div>
    </div>

    @foreach($available_icons ?? $icons as $icon)
        <template data-desktop-icon-template="{{ $icon['key'] }}">
            @include('partials.desktop.icon', ['icon' => $icon])
        </template>
    @endforeach

    @if($canCustomizeDesktop)
        <aside class="win desktop-customize-panel hidden" id="desktopCustomizePanel"
               data-desktop-customize-panel aria-labelledby="desktopCustomizeTitle" aria-hidden="true">
            <header class="win-titlebar">
                <div class="win-title">
                    @include('partials.icon', ['type' => 'gear', 'size' => 14])
                    <span id="desktopCustomizeTitle">Customize Desktop</span>
                </div>
                <button type="button" class="win-btn" data-desktop-customize-close aria-label="Close Customize panel">×</button>
            </header>
            <div class="desktop-customize-body">
                <div class="desktop-customize-tabs" role="tablist" aria-label="Customize options">
                    <button type="button" role="tab" class="desktop-customize-tab is-active"
                            id="desktopWallpaperTab" aria-controls="desktopWallpaperPanel" aria-selected="true"
                            data-customize-tab="wallpaper">Wallpaper</button>
                    <button type="button" role="tab" class="desktop-customize-tab"
                            id="desktopWidgetsTab" aria-controls="desktopWidgetsPanel" aria-selected="false"
                            data-customize-tab="widgets">Widgets</button>
                    <button type="button" role="tab" class="desktop-customize-tab"
                            id="desktopIconsTab" aria-controls="desktopIconsPanel" aria-selected="false"
                            data-customize-tab="icons">Icons</button>
                </div>
                <section class="desktop-customize-list" id="desktopWallpaperPanel" role="tabpanel"
                         aria-labelledby="desktopWallpaperTab" data-customize-content="wallpaper">
                    @foreach(['preset' => 'Presets', 'color' => 'Colors', 'pattern' => 'Patterns'] as $wallpaperCategory => $categoryLabel)
                        <div class="desktop-wallpaper-section">
                            <h3>{{ $categoryLabel }}</h3>
                            <div class="desktop-wallpaper-choices">
                                @foreach(\App\Services\DesktopRegistry::WALLPAPERS[$wallpaperCategory] as $wallpaperKey)
                                    <button type="button" class="desktop-wallpaper-choice"
                                            data-wallpaper-choice
                                            data-wallpaper-type="{{ $wallpaperCategory }}"
                                            data-wallpaper-value="{{ $wallpaperKey }}"
                                            aria-pressed="false">
                                        <span class="desktop-wallpaper-swatch"
                                              data-wallpaper-preview
                                              data-wallpaper-type="{{ $wallpaperCategory }}"
                                              data-wallpaper-value="{{ $wallpaperKey }}"
                                              data-wallpaper-mode="fill"
                                              aria-hidden="true"></span>
                                        <span>{{ ucfirst(str_replace('-', ' ', $wallpaperKey)) }}</span>
                                    </button>
                                @endforeach
                            </div>
                        </div>
                    @endforeach
                    <div class="desktop-wallpaper-section">
                        <h3>Upload</h3>
                        <input type="file" id="wallpaperInput" accept="image/jpeg,image/png,image/webp,image/gif"
                               data-wallpaper-file-input hidden
                               onchange="openImageAdjustModal(this, 'wallpaper')">
                        <button type="button" class="settings-btn" data-wallpaper-upload-trigger>Choose image…</button>
                        <button type="button" class="settings-btn" data-wallpaper-use-saved hidden>Use saved upload</button>
                        <div class="desktop-wallpaper-upload-preview" data-wallpaper-upload-preview hidden>
                            <img data-wallpaper-upload-thumbnail alt="Selected wallpaper preview">
                            <span data-wallpaper-upload-label></span>
                        </div>
                    </div>
                    <label class="desktop-wallpaper-mode">
                        <span>Display mode</span>
                        <select class="settings-input" data-wallpaper-mode>
                            @foreach(\App\Services\DesktopRegistry::WALLPAPER_MODES as $mode)
                                <option value="{{ $mode }}">{{ ucfirst($mode) }}</option>
                            @endforeach
                        </select>
                    </label>
                    <p class="settings-hint" data-wallpaper-mode-hint>Display mode applies to presets and uploads. Colors and patterns use Fill.</p>
                </section>
                <section class="desktop-customize-list" id="desktopWidgetsPanel" role="tabpanel"
                         aria-labelledby="desktopWidgetsTab" data-customize-content="widgets">
                    @foreach(\App\Services\DesktopRegistry::WIDGETS as $type => $definition)
                        @php
                            $view = $definition['views'][$definition['default_view']];
                            $size = $view['sizes'][$view['default_size']];
                        @endphp
                        <div class="desktop-customize-widget">
                            <button type="button" class="desktop-customize-item"
                                    data-customize-widget="{{ $type }}"
                                    data-widget-title="{{ $definition['title'] }}"
                                    data-widget-view="{{ $definition['default_view'] }}"
                                    data-widget-width="{{ $size['w'] }}"
                                    data-widget-height="{{ $size['h'] }}"
                                    data-widget-sizes='@json($view['sizes'])'
                                    data-widget-icon="{{ $definition['icon'] }}"
                                    aria-pressed="false">
                                <span class="desktop-customize-item-icon" data-customize-widget-icon>
                                    @include('partials.icon', ['type' => $definition['icon'], 'size' => 16])
                                </span>
                                <span>{{ $definition['title'] }}</span>
                                <span class="desktop-customize-item-action" data-widget-action-label>Add</span>
                            </button>
                            <div class="desktop-customize-widget-options" data-widget-options-for="{{ $type }}" hidden>
                                <span class="desktop-customize-field-label">View</span>
                                <div class="desktop-customize-view-options">
                                    @foreach($definition['views'] as $viewName => $viewDefinition)
                                        @php $locked = \App\Services\DesktopRegistry::isLocked($viewDefinition); @endphp
                                        <button type="button" class="desktop-customize-view"
                                                data-customize-widget-view="{{ $type }}"
                                                data-view-name="{{ $viewName }}"
                                                data-view-default-size="{{ $viewDefinition['default_size'] }}"
                                                data-view-sizes='@json($viewDefinition['sizes'])'
                                                aria-pressed="false" @disabled($locked)>
                                            <span class="desktop-customize-view-name">
                                                {{ ucfirst(str_replace('-', ' ', $viewName)) }}
                                                @if($locked)
                                                    <span class="desktop-customize-lock" aria-label="Locked">
                                                        @include('partials.icon', ['type' => 'lock', 'size' => 14])
                                                    </span>
                                                @endif
                                            </span>
                                            <span class="desktop-customize-view-details">
                                                Default {{ $viewDefinition['default_size'] }} · Sizes {{ implode(', ', array_keys($viewDefinition['sizes'])) }}
                                            </span>
                                        </button>
                                    @endforeach
                                </div>
                                @foreach($definition['views'] as $viewName => $viewDefinition)
                                    @php $sizeViewLocked = \App\Services\DesktopRegistry::isLocked($viewDefinition); @endphp
                                    <div class="desktop-customize-size-options" data-widget-size-options="{{ $type }}"
                                         data-widget-size-view="{{ $viewName }}" hidden>
                                        <span class="desktop-customize-field-label">Size</span>
                                        @foreach($viewDefinition['sizes'] as $sizeName => $dimensions)
                                            <button type="button" class="desktop-customize-size"
                                                    data-customize-size="{{ $type }}"
                                                    data-size-view="{{ $viewName }}"
                                                    data-size-name="{{ $sizeName }}"
                                                    data-size-width="{{ $dimensions['w'] }}"
                                                    data-size-height="{{ $dimensions['h'] }}"
                                                    aria-pressed="false" @disabled($sizeViewLocked)>
                                                {{ $sizeName }}
                                            </button>
                                        @endforeach
                                    </div>
                                @endforeach
                                <div class="desktop-customize-hint hidden" data-widget-hint-for="{{ $type }}" role="status" aria-live="polite"></div>
                            </div>
                        </div>
                    @endforeach
                </section>
                <section class="desktop-customize-list hidden" id="desktopIconsPanel" role="tabpanel"
                         aria-labelledby="desktopIconsTab" data-customize-content="icons">
                    @foreach($available_icons ?? $icons as $icon)
                        <button type="button" class="desktop-customize-item"
                                data-customize-icon="{{ $icon['key'] }}"
                                data-default-x="{{ $icon['x'] }}"
                                data-default-y="{{ $icon['y'] }}"
                                aria-pressed="false">
                            <span class="desktop-customize-item-icon">
                                @if (! empty($icon['image']))
                                    <img class="desktop-icon-image" src="{{ $icon['image'] }}" alt="">
                                @elseif (str_starts_with($icon['key'], 'space:'))
                                    <span class="desktop-icon-letter" aria-hidden="true">{{ mb_strtoupper(mb_substr($icon['label'], 0, 1)) }}</span>
                                @else
                                    @include('partials.icon', ['type' => $icon['icon'], 'size' => 16])
                                @endif
                            </span>
                            <span>{{ $icon['label'] }}</span>
                            <span class="desktop-customize-item-action" data-icon-action-label>Show</span>
                        </button>
                    @endforeach
                </section>
                <div class="desktop-customize-status" data-desktop-customize-status role="status" aria-live="polite"></div>
                <footer class="desktop-customize-actions">
                    <button type="button" class="settings-btn settings-btn-danger" data-desktop-save>Done</button>
                    <button type="button" class="settings-btn" data-desktop-cancel>Cancel</button>
                    <button type="button" class="settings-btn" data-desktop-reset>Reset to default</button>
                </footer>
            </div>
        </aside>
    @endif
</div>

@if($showImageAdjust)
    @include('partials.image-adjust-modal')
@endif

@include('partials.desktop.view-toggle-script')

@push('scripts')
<script src="{{ asset('js/desktop-widgets.js') }}"></script>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        window.PresenceFriends.init('desktopFriendsList', { reorder: false, intervalMs: 20000 });
    });
</script>
@if($canCustomizeDesktop)
<script src="{{ asset('js/desktop-edit.js') }}"></script>
@endif
@endpush
