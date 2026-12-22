// Desktop shell: Start menu, tray flyouts, clock, window controls
// (maximize / minimize / close), and persistent taskbar window buttons.
(function () {
    'use strict';

    var MAX_KEY = 'desktop:maximized';   // raw '1' / '0' (also read by an inline <head> script)
    var WINDOWS_KEY = 'aethercore.desktop.windows';
    var memoryWindows = [];

    function load(key, fallback) {
        try {
            var v = JSON.parse(localStorage.getItem(key));
            return v == null ? fallback : v;
        } catch (e) { return fallback; }
    }
    function save(key, value) {
        try { localStorage.setItem(key, JSON.stringify(value)); } catch (e) { /* storage unavailable */ }
    }
    function qsa(sel, root) { return Array.prototype.slice.call((root || document).querySelectorAll(sel)); }
    function pathFor(url) {
        var link = document.createElement('a');
        link.href = url;
        return link.pathname;
    }

    function loadWindows() {
        try {
            var stored = JSON.parse(localStorage.getItem(WINDOWS_KEY));
            if (Array.isArray(stored)) {
                memoryWindows = stored.filter(function (item) {
                    return item && typeof item.url === 'string' && typeof item.title === 'string';
                }).map(function (item) {
                    return { url: item.url, title: item.title };
                });
            }
        } catch (e) {
            // Use the in-memory list when storage is unavailable or invalid.
        }
        return memoryWindows;
    }

    function saveWindows(windows) {
        memoryWindows = windows;
        try { localStorage.setItem(WINDOWS_KEY, JSON.stringify(windows)); } catch (e) { /* storage unavailable */ }
    }

    // ===== POPUPS (Start menu + tray flyouts) =====
    function setExpanded(panel, value) {
        qsa('[data-popup-toggle="' + panel.id + '"]').forEach(function (t) {
            t.setAttribute('aria-expanded', String(value));
        });
    }
    function closeAll(except) {
        qsa('[data-popup]').forEach(function (panel) {
            if (panel === except || panel.classList.contains('hidden')) return;
            panel.classList.add('hidden');
            setExpanded(panel, false);
        });
    }
    function togglePopup(panel) {
        var willOpen = panel.classList.contains('hidden');
        closeAll(willOpen ? panel : null);
        panel.classList.toggle('hidden', !willOpen);
        setExpanded(panel, willOpen);
        if (willOpen && panel.id === 'startMenu') {
            var first = panel.querySelector('.start-item');
            if (first) first.focus();
        }
    }

    document.addEventListener('click', function (e) {
        var trigger = e.target.closest('[data-popup-toggle]');
        if (trigger) {
            var panel = document.getElementById(trigger.dataset.popupToggle);
            if (panel) togglePopup(panel);
            return;
        }

        var opener = e.target.closest('[data-open-modal]');
        if (opener) {
            document.getElementById(opener.dataset.openModal)?.classList.remove('hidden');
            closeAll(null);
            return;
        }

        var collapser = e.target.closest('[data-collapse-toggle]');
        if (collapser) {
            var target = document.getElementById(collapser.dataset.collapseToggle);
            if (target) {
                var open = target.classList.toggle('hidden') === false;
                collapser.setAttribute('aria-expanded', String(open));
            }
            return;
        }

        // Picking a link inside a popup closes it; clicks elsewhere close all.
        if (!e.target.closest('[data-popup]')) closeAll(null);
    });

    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') return;
        if (document.getElementById('toastConfirmOverlay')) return; // confirm dialog owns Esc
        var open = qsa('[data-popup]').filter(function (p) { return !p.classList.contains('hidden'); })[0];
        if (!open) return;
        closeAll(null);
        document.querySelector('[data-popup-toggle="' + open.id + '"]')?.focus();
    });

    // ===== CLOCK (viewer's local time) =====
    var clock = document.getElementById('trayClock');
    if (clock) {
        var timeFmt = new Intl.DateTimeFormat(undefined, { hour: 'numeric', minute: '2-digit' });
        var dateFmt = new Intl.DateTimeFormat(undefined, { dateStyle: 'full' });
        var tick = function () {
            var now = new Date();
            clock.textContent = timeFmt.format(now);
            clock.title = dateFmt.format(now);
            clock.setAttribute('datetime', now.toISOString());
        };
        tick();
        setInterval(tick, 15000);
    }

    // ===== NOW PLAYING (tray note) =====
    var np = document.getElementById('trayNowPlaying');
    if (np && np.dataset.url) {
        var pollNowPlaying = function () {
            fetch(np.dataset.url, { headers: { 'Accept': 'application/json' } })
                .then(function (r) { return r.ok ? r.json() : Promise.reject(); })
                .then(function (data) {
                    var text = data.now_playing
                        ? data.now_playing.name + ' \u2014 ' + data.now_playing.artist
                        : 'Nothing playing';
                    np.title = text;
                    np.setAttribute('aria-label', data.now_playing ? 'Now playing: ' + text : text);
                    np.classList.toggle('is-playing', !!data.now_playing);
                })
                .catch(function () { /* try again next interval */ });
        };
        pollNowPlaying();
        setInterval(pollNowPlaying, 20000);
    }

    // ===== BUDDY LIST PRESENCE =====
    if (window.PresenceFriends && document.getElementById('buddyList')) {
        window.PresenceFriends.init('buddyList', { reorder: true, intervalMs: 15000 });
    }

    // "Find People" Start entry lands on /friends?focus=search
    if (new URLSearchParams(window.location.search).get('focus') === 'search') {
        document.querySelector('.friends-search-input')?.focus();
    }

    // ===== PERSISTENT TASKBAR WINDOWS =====
    var win = document.getElementById('appWindow');
    var strip = document.getElementById('taskWindows');
    var closeTpl = document.getElementById('taskCloseIcon');
    var currentPath = window.location.pathname;
    var homeUrl = win ? win.dataset.homeUrl : '/profile';
    var homePath = pathFor(homeUrl);
    var windows = loadWindows().filter(function (item) {
        return pathFor(item.url) !== homePath;
    });
    if (windows.length !== memoryWindows.length) saveWindows(windows);

    if (win) {
        var currentUrl = win.dataset.windowUrl;
        var currentTitle = win.dataset.windowTitle;

        if (pathFor(currentUrl) !== homePath) {
            var existing = windows.filter(function (item) {
                return pathFor(item.url) === currentPath;
            })[0];

            if (existing) {
                existing.url = currentUrl;
                existing.title = currentTitle;
            } else {
                windows.push({ url: currentUrl, title: currentTitle });
            }
            saveWindows(windows);
        }
    }

    function removeWindow(targetUrl) {
        var targetPath = pathFor(targetUrl);
        windows = windows.filter(function (item) {
            return pathFor(item.url) !== targetPath;
        });
        saveWindows(windows);
    }

    function closeCurrentWindow(event) {
        event.preventDefault();
        if (win && pathFor(win.dataset.windowUrl) !== homePath) {
            removeWindow(win.dataset.windowUrl);
        }
        window.location.href = homeUrl;
    }

    if (strip) {
        strip.textContent = '';
        windows.forEach(function (item) {
            var group = document.createElement('div');
            group.className = 'task-window';

            var button = document.createElement('button');
            button.type = 'button';
            button.className = 'task-btn';
            button.dataset.windowUrl = item.url;
            button.setAttribute('aria-label', item.title);
            if (pathFor(item.url) === currentPath) {
                button.classList.add('is-active');
                button.setAttribute('aria-current', 'page');
            }

            var label = document.createElement('span');
            label.textContent = item.title;
            button.appendChild(label);
            button.addEventListener('click', function () {
                window.location.href = item.url;
            });

            var close = document.createElement('button');
            close.type = 'button';
            close.className = 'task-x';
            close.setAttribute('aria-label', 'Close ' + item.title);
            if (closeTpl) close.appendChild(closeTpl.content.cloneNode(true));
            close.addEventListener('click', function () {
                var isCurrent = pathFor(item.url) === currentPath;
                removeWindow(item.url);
                group.remove();
                if (isCurrent) window.location.href = homeUrl;
            });

            group.appendChild(button);
            group.appendChild(close);
            strip.appendChild(group);
        });
    }

    // ===== WINDOW CONTROLS =====
    if (!win) return;

    var url = win.dataset.windowUrl;

    var maxBtn = win.querySelector('[data-win-action="maximize"]');
    if (maxBtn) {
        var syncMax = function () {
            var on = document.documentElement.classList.contains('win-maximized');
            maxBtn.setAttribute('aria-pressed', String(on));
            maxBtn.setAttribute('aria-label', on ? 'Restore' : 'Maximize');
            maxBtn.title = on ? 'Restore' : 'Maximize';
        };
        maxBtn.addEventListener('click', function () {
            var on = document.documentElement.classList.toggle('win-maximized');
            try { localStorage.setItem(MAX_KEY, on ? '1' : '0'); } catch (e) { /* ignore */ }
            syncMax();
        });
        syncMax();
    }

    var minBtn = win.querySelector('[data-win-action="minimize"]');
    if (minBtn) {
        minBtn.addEventListener('click', function () {
            saveWindows(windows);
            window.location.href = homeUrl;
        });
    }

    var closeBtn = win.querySelector('[data-win-action="close"]');
    if (closeBtn) {
        closeBtn.addEventListener('click', closeCurrentWindow);
    }
})();
