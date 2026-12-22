(function () {
    'use strict';

    var storageKey = 'aethercore.desktop.view';
    var toggle = document.querySelector('[data-desktop-view-toggle]');
    var root = document.querySelector('[data-desktop-root]');

    if (!toggle || !root) {
        return;
    }

    function applyView(view) {
        var nextView = view === 'list' ? 'list' : 'desktop';
        root.setAttribute('data-desktop-view', nextView);
        toggle.setAttribute('aria-pressed', nextView === 'list' ? 'true' : 'false');

        var label = toggle.querySelector('[data-desktop-view-label]');
        if (label) {
            label.textContent = nextView === 'list' ? 'Desktop view' : 'List view';
        }
    }

    var storedView = null;
    try {
        storedView = window.localStorage.getItem(storageKey);
    } catch (error) {
        storedView = null;
    }

    applyView(storedView);

    toggle.addEventListener('click', function () {
        var nextView = root.getAttribute('data-desktop-view') === 'list' ? 'desktop' : 'list';
        applyView(nextView);

        try {
            window.localStorage.setItem(storageKey, nextView);
        } catch (error) {
            // The view still toggles when localStorage is unavailable.
        }
    });
})();
