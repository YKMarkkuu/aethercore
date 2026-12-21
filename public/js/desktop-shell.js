// Desktop shell: Start menu, tray flyouts, clock, window controls
// (maximize / minimize / close), minimized-window taskbar buttons.
// Server-rendered pages stay the source of truth: "minimize" just stores
// the page's URL + title and returns to the desktop home; the taskbar
// button reopens that URL. Inert on pages without #appWindow.
(function () {
    'use strict';

    var MAX_KEY = 'desktop:maximized';   // raw '1' / '0' (also read by an inline <head> script)
    var MIN_KEY = 'desktop:minimized';   // JSON [{url, title}]
    var MAX_MINIMIZED = 6;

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

    // ===== WINDOW CONTROLS =====
    var win = document.getElementById('appWindow');
    if (!win) return;

    var url = win.dataset.windowUrl;
    var title = win.dataset.windowTitle;
    var homeUrl = win.dataset.homeUrl;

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
            var list = load(MIN_KEY, []).filter(function (w) { return w.url !== url; });
            list.unshift({ url: url, title: title });
            save(MIN_KEY, list.slice(0, MAX_MINIMIZED));
            window.location.href = homeUrl;
        });
    }

    // Minimized windows: taskbar buttons that reopen the same URL.
    var strip = document.getElementById('taskWindows');
    var closeTpl = document.getElementById('taskCloseIcon');
    var minimized = load(MIN_KEY, []).filter(function (w) { return w.url !== url; });
    if (minimized.length !== load(MIN_KEY, []).length) save(MIN_KEY, minimized); // opened one: drop it

    function forget(target) {
        save(MIN_KEY, load(MIN_KEY, []).filter(function (w) { return w.url !== target; }));
    }

    if (strip) {
        minimized.forEach(function (w) {
            var btn = document.createElement('a');
            btn.className = 'task-btn';
            btn.href = w.url;
            var label = document.createElement('span');
            label.textContent = w.title;
            btn.appendChild(label);
            btn.addEventListener('click', function () { forget(w.url); });

            var x = document.createElement('button');
            x.type = 'button';
            x.className = 'task-x';
            x.setAttribute('aria-label', 'Close ' + w.title);
            if (closeTpl) x.appendChild(closeTpl.content.cloneNode(true));
            x.addEventListener('click', function (e) {
                e.preventDefault();
                e.stopPropagation();
                forget(w.url);
                btn.remove();
            });
            btn.appendChild(x);
            strip.appendChild(btn);
        });
    }
})();
