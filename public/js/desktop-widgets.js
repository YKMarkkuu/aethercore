// Paint from cache first, then swap in fresh Last.fm widget HTML.
(function () {
    'use strict';

    // Scripts inserted through innerHTML don't run; re-create them so they do.
    function runScripts(root) {
        root.querySelectorAll('script').forEach(function (old) {
            var script = document.createElement('script');
            script.textContent = old.textContent;
            old.replaceWith(script);
        });
    }

    function giveUp(body) {
        if (!body.querySelector('.desktop-skeleton')) return; // keep the cached copy
        var p = document.createElement('p');
        p.className = 'desktop-widget-empty';
        p.textContent = 'Nothing to show yet';
        body.replaceChildren(p);
    }

    document.querySelectorAll('[data-widget-refresh]').forEach(function (body) {
        fetch(body.dataset.widgetRefresh, { headers: { 'Accept': 'text/html' } })
            .then(function (r) {
                if (r.status !== 200 || r.redirected) return null;
                return r.text();
            })
            .then(function (html) {
                if (!html) return giveUp(body);
                if (body.contains(document.activeElement)) return; // in use
                body.innerHTML = html;
                runScripts(body);
            })
            .catch(function () { giveUp(body); });
    });
})();
