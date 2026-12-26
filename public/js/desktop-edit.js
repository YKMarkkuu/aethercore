(function () {
    'use strict';

    var root = document.querySelector('[data-desktop-root][data-desktop-can-customize="true"]');
    if (!root) return;

    var grid = root.querySelector('.desktop-grid');
    var panel = root.querySelector('[data-desktop-customize-panel]');
    var ghost = root.querySelector('[data-desktop-drag-ghost]');
    var status = root.querySelector('[data-desktop-customize-status]');
    var columns = Number(root.dataset.desktopColumns);
    var rows = Number(root.dataset.desktopRows);
    var iconWidth = Number(root.dataset.desktopIconWidth);
    var iconHeight = Number(root.dataset.desktopIconHeight);
    var inFlight = false;
    var editing = false;
    var drag = null;
    var layout;

    try {
        layout = JSON.parse(root.dataset.desktopLayout);
    } catch (error) {
        console.error('Could not read desktop layout for editing.', error);
        return;
    }

    if (!grid || !panel || !ghost || !Array.isArray(layout.widgets) || !Array.isArray(layout.icons)) {
        console.error('Desktop edit mode is missing required layout markup.');
        return;
    }

    function setStatus(message, isError) {
        if (status) status.textContent = message;
        if (isError && window.Toast) window.Toast.show(message, 'error');
    }

    function allRecords() {
        return layout.widgets.map(function (item) {
            return { record: item, width: item.w, height: item.h };
        }).concat(layout.icons.map(function (item) {
            return { record: item, width: iconWidth, height: iconHeight };
        }));
    }

    function overlaps(a, b) {
        return a.x < b.x + b.width && a.x + a.width > b.x
            && a.y < b.y + b.height && a.y + a.height > b.y;
    }

    function canPlace(x, y, width, height, excluded) {
        if (!Number.isInteger(x) || !Number.isInteger(y) || x < 0 || y < 0
            || x + width > columns || y + height > rows) return false;

        var candidate = { x: x, y: y, width: width, height: height };
        return allRecords().every(function (item) {
            return item.record === excluded || !overlaps(candidate, {
                x: item.record.x,
                y: item.record.y,
                width: item.width,
                height: item.height,
            });
        });
    }

    function freeCell(width, height, preferredX, preferredY) {
        if (canPlace(preferredX, preferredY, width, height, null)) {
            return { x: preferredX, y: preferredY };
        }
        for (var y = 0; y <= rows - height; y += 1) {
            for (var x = 0; x <= columns - width; x += 1) {
                if (canPlace(x, y, width, height, null)) return { x: x, y: y };
            }
        }
        return null;
    }

    function recordFor(element) {
        if (element.hasAttribute('data-desktop-widget')) {
            return layout.widgets.filter(function (item) {
                return item.id === element.dataset.widgetId;
            })[0] || null;
        }
        return layout.icons.filter(function (item) {
            return item.key === element.dataset.iconKey;
        })[0] || null;
    }

    function dimensionsFor(element) {
        return {
            width: Number(element.dataset.desktopW),
            height: Number(element.dataset.desktopH),
        };
    }

    function applyPosition(element, record) {
        element.dataset.desktopX = String(record.x);
        element.dataset.desktopY = String(record.y);
        element.style.setProperty('--desktop-x', record.x);
        element.style.setProperty('--desktop-y', record.y);
    }

    function updatePanel() {
        Array.prototype.forEach.call(panel.querySelectorAll('[data-customize-widget]'), function (button) {
            var exists = layout.widgets.some(function (item) {
                return item.type === button.dataset.customizeWidget;
            });
            button.setAttribute('aria-pressed', String(exists));
            button.querySelector('[data-widget-action-label]').textContent = exists ? 'Remove' : 'Add';
        });
        Array.prototype.forEach.call(panel.querySelectorAll('[data-customize-icon]'), function (button) {
            var key = button.dataset.customizeIcon;
            var visible = layout.icons.some(function (item) { return item.key === key; });
            button.setAttribute('aria-pressed', String(visible));
            button.querySelector('[data-icon-action-label]').textContent = visible ? 'Hide' : 'Show';
        });
    }

    function setGridMetrics() {
        var width = grid.getBoundingClientRect().width / columns;
        grid.style.setProperty('--desktop-cell-width', width + 'px');
        grid.style.setProperty('--desktop-cell-height', '50px');
    }

    function enterEditMode() {
        if (editing) return;
        editing = true;
        root.dataset.desktopEdit = 'true';
        root.dataset.desktopView = 'desktop';
        panel.classList.remove('hidden');
        panel.setAttribute('aria-hidden', 'false');
        root.querySelectorAll('[data-desktop-widget]').forEach(function (item) {
            item.tabIndex = 0;
        });
        setGridMetrics();
        updatePanel();
        closeStartMenu();
    }

    function closeStartMenu() {
        var menu = document.getElementById('startMenu');
        if (menu) menu.classList.add('hidden');
        var toggle = document.querySelector('[data-popup-toggle="startMenu"]');
        if (toggle) toggle.setAttribute('aria-expanded', 'false');
    }

    document.addEventListener('click', function (event) {
        if (!event.target.closest('[data-desktop-customize-open]')) return;
        if (editing) cancelChanges();
        else enterEditMode();
    });

    function cancelChanges() {
        window.location.reload();
    }

    function finishRequest() {
        inFlight = false;
        panel.querySelectorAll('button').forEach(function (button) {
            button.disabled = false;
        });
    }

    function sendLayout(value) {
        if (inFlight) return;

        var csrf = document.querySelector('meta[name="csrf-token"]');
        if (!csrf || !csrf.content) {
            setStatus('Unable to save: the CSRF token is missing.', true);
            return;
        }

        inFlight = true;
        panel.querySelectorAll('button').forEach(function (button) {
            button.disabled = true;
        });
        setStatus('Saving desktop…', false);

        fetch(root.dataset.desktopSaveUrl, {
            method: 'PATCH',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf.content,
            },
            body: JSON.stringify({ layout: value }),
        }).then(function (response) {
            return response.json().then(function (data) {
                if (!response.ok) {
                    var errors = data.errors ? Object.values(data.errors).reduce(function (all, messages) {
                        return all.concat(messages);
                    }, []) : [];
                    throw new Error(errors[0] || data.message || 'Unable to save the desktop.');
                }
                if (!data.ok) throw new Error('The desktop could not be saved.');
                window.location.reload();
            });
        }).catch(function (error) {
            setStatus(error.message || 'Unable to save the desktop.', true);
            finishRequest();
        });
    }

    function showGhost(x, y, width, height) {
        var visualX = Math.max(0, Math.min(columns - width, x));
        var visualY = Math.max(0, Math.min(rows - height, y));
        ghost.style.setProperty('--desktop-x', visualX);
        ghost.style.setProperty('--desktop-y', visualY);
        ghost.style.setProperty('--desktop-w', width);
        ghost.style.setProperty('--desktop-h', height);
        ghost.classList.remove('hidden');
    }

    function clearDrag(rejected) {
        if (!drag) return;
        drag.element.classList.remove('is-desktop-dragging');
        if (rejected) {
            drag.element.classList.remove('desktop-drop-rejected');
            void drag.element.offsetWidth;
            drag.element.classList.add('desktop-drop-rejected');
        }
        ghost.classList.add('hidden');
        drag = null;
    }

    function findElement(record) {
        if (record.type) return null;
        return Array.prototype.find.call(root.querySelectorAll('[data-desktop-item]'), function (element) {
            return (element.hasAttribute('data-desktop-widget') && element.dataset.widgetId === record.id)
                || (element.hasAttribute('data-desktop-icon') && element.dataset.iconKey === record.key);
        }) || null;
    }

    function moveItem(element, x, y) {
        var record = recordFor(element);
        var dimensions = dimensionsFor(element);
        if (!record) return false;
        if (!canPlace(x, y, dimensions.width, dimensions.height, record)) {
            element.classList.remove('desktop-drop-rejected');
            void element.offsetWidth;
            element.classList.add('desktop-drop-rejected');
            return false;
        }
        record.x = x;
        record.y = y;
        applyPosition(element, record);
        return true;
    }

    function createWidget(button, record) {
        var widget = document.createElement('article');
        widget.className = 'desktop-widget-frame';
        widget.dataset.desktopItem = '';
        widget.dataset.desktopWidget = '';
        widget.dataset.widgetId = record.id;
        widget.dataset.widgetType = record.type;
        widget.dataset.widgetView = record.view;
        widget.dataset.desktopW = String(record.w);
        widget.dataset.desktopH = String(record.h);
        widget.tabIndex = 0;

        var header = document.createElement('header');
        header.className = 'desktop-widget-title';
        var icon = button.querySelector('[data-customize-widget-icon]');
        if (icon) header.appendChild(icon.cloneNode(true));
        var title = document.createElement('span');
        title.textContent = button.dataset.widgetTitle;
        header.appendChild(title);
        var handle = document.createElement('span');
        handle.className = 'desktop-item-handle';
        handle.setAttribute('aria-hidden', 'true');
        handle.textContent = 'Move';
        header.appendChild(handle);
        var remove = document.createElement('button');
        remove.type = 'button';
        remove.className = 'desktop-widget-remove';
        remove.dataset.widgetRemove = '';
        remove.setAttribute('aria-label', 'Remove ' + button.dataset.widgetTitle + ' widget');
        remove.textContent = '×';
        header.appendChild(remove);

        var body = document.createElement('div');
        body.className = 'desktop-widget-body';
        var empty = document.createElement('p');
        empty.className = 'desktop-widget-empty';
        empty.textContent = 'Save to load this widget.';
        body.appendChild(empty);

        widget.appendChild(header);
        widget.appendChild(body);
        applyPosition(widget, record);
        widget.style.setProperty('--desktop-w', record.w);
        widget.style.setProperty('--desktop-h', record.h);
        root.querySelector('.desktop-list-widgets').appendChild(widget);
        return widget;
    }

    function addWidget(button) {
        var type = button.dataset.customizeWidget;
        if (layout.widgets.some(function (item) { return item.type === type; })) return;
        var width = Number(button.dataset.widgetWidth);
        var height = Number(button.dataset.widgetHeight);
        var position = freeCell(width, height, 5, 0);
        if (!position) {
            setStatus('There is not enough room for that widget.', true);
            return;
        }
        var id = 'w-' + type;
        var suffix = 1;
        while (layout.widgets.some(function (item) { return item.id === id; })) {
            id = 'w-' + type + '-' + suffix;
            suffix += 1;
        }
        var record = {
            id: id,
            type: type,
            view: button.dataset.widgetView,
            x: position.x,
            y: position.y,
            w: width,
            h: height,
        };
        layout.widgets.push(record);
        createWidget(button, record).focus();
        updatePanel();
    }

    function removeWidget(element) {
        var record = recordFor(element);
        if (!record) return;
        layout.widgets = layout.widgets.filter(function (item) { return item !== record; });
        element.remove();
        updatePanel();
    }

    function toggleIcon(button) {
        var key = button.dataset.customizeIcon;
        var existing = layout.icons.filter(function (item) { return item.key === key; })[0];
        if (existing) {
            layout.icons = layout.icons.filter(function (item) { return item.key !== key; });
            if (!layout.hidden_icons.includes(key)) layout.hidden_icons.push(key);
            var element = findElement(existing);
            if (element) element.closest('li').remove();
            updatePanel();
            return;
        }

        var position = freeCell(
            iconWidth,
            iconHeight,
            Number(button.dataset.defaultX),
            Number(button.dataset.defaultY)
        );
        if (!position) {
            setStatus('There is not enough room for that icon.', true);
            return;
        }

        var template = root.querySelector('template[data-desktop-icon-template="' + key + '"]');
        if (!template) {
            setStatus('That icon is no longer available.', true);
            return;
        }
        layout.hidden_icons = layout.hidden_icons.filter(function (item) { return item !== key; });
        var record = { key: key, x: position.x, y: position.y };
        var listItem = template.content.firstElementChild.cloneNode(true);
        var element = listItem.querySelector('[data-desktop-icon]');
        applyPosition(element, record);
        layout.icons.push(record);
        root.querySelector('.desktop-list-icons').appendChild(listItem);
        element.focus();
        updatePanel();
    }

    function selectTab(tab) {
        panel.querySelectorAll('[data-customize-tab]').forEach(function (button) {
            var active = button.dataset.customizeTab === tab;
            button.classList.toggle('is-active', active);
            button.setAttribute('aria-selected', String(active));
        });
        panel.querySelectorAll('[data-customize-content]').forEach(function (content) {
            content.classList.toggle('hidden', content.dataset.customizeContent !== tab);
        });
    }

    root.addEventListener('contextmenu', function (event) {
        if (event.target.closest('[data-desktop-item]') || !event.target.closest('.desktop-grid')) return;
        event.preventDefault();
        enterEditMode();
    });

    root.addEventListener('pointerdown', function (event) {
        if (!editing || event.button !== 0) return;
        var element = event.target.closest('[data-desktop-item]');
        if (!element || event.target.closest('[data-widget-remove]')) return;
        var record = recordFor(element);
        if (!record) return;
        event.preventDefault();
        element.focus();
        drag = {
            element: element,
            record: record,
            pointerId: event.pointerId,
            startX: event.clientX,
            startY: event.clientY,
            x: record.x,
            y: record.y,
            moved: false,
        };
        if (element.setPointerCapture) element.setPointerCapture(event.pointerId);
    });

    window.addEventListener('pointermove', function (event) {
        if (!drag || event.pointerId !== drag.pointerId) return;
        if (!drag.moved && Math.hypot(event.clientX - drag.startX, event.clientY - drag.startY) < 3) return;
        drag.moved = true;
        var rect = grid.getBoundingClientRect();
        var metrics = grid.getBoundingClientRect().width / columns;
        drag.x = Math.floor((event.clientX - rect.left) / metrics);
        drag.y = Math.floor((event.clientY - rect.top) / 50);
        var dimensions = dimensionsFor(drag.element);
        showGhost(drag.x, drag.y, dimensions.width, dimensions.height);
    });

    window.addEventListener('pointerup', function (event) {
        if (!drag || event.pointerId !== drag.pointerId) return;
        var rejected = false;
        if (drag.moved) rejected = !moveItem(drag.element, drag.x, drag.y);
        clearDrag(rejected);
    });

    window.addEventListener('pointercancel', function () {
        clearDrag(false);
    });

    root.addEventListener('click', function (event) {
        if (!editing) return;

        var removeButton = event.target.closest('[data-widget-remove]');
        if (removeButton) {
            event.preventDefault();
            removeWidget(removeButton.closest('[data-desktop-widget]'));
            return;
        }
        var tab = event.target.closest('[data-customize-tab]');
        if (tab) {
            selectTab(tab.dataset.customizeTab);
            return;
        }
        var widgetButton = event.target.closest('[data-customize-widget]');
        if (widgetButton) {
            var existing = Array.prototype.find.call(root.querySelectorAll('[data-desktop-widget]'), function (item) {
                return item.dataset.widgetType === widgetButton.dataset.customizeWidget;
            });
            if (existing) removeWidget(existing);
            else addWidget(widgetButton);
            return;
        }
        var iconButton = event.target.closest('[data-customize-icon]');
        if (iconButton) {
            toggleIcon(iconButton);
            return;
        }
        if (event.target.closest('[data-desktop-save]')) {
            sendLayout(layout);
            return;
        }
        if (event.target.closest('[data-desktop-cancel]') || event.target.closest('[data-desktop-customize-close]')) {
            cancelChanges();
            return;
        }
        if (event.target.closest('[data-desktop-reset]')) {
            if (window.confirm('Reset your desktop layout to the default? This saves immediately.')) {
                sendLayout(null);
            }
            return;
        }
        if (event.target.closest('[data-desktop-item]')) event.preventDefault();
    });

    root.addEventListener('keydown', function (event) {
        if (!editing) return;
        var element = event.target.closest('[data-desktop-item]');
        if (!element || event.target.closest('[data-widget-remove]')) return;

        if (event.key === 'Delete') {
            event.preventDefault();
            if (element.hasAttribute('data-desktop-widget')) removeWidget(element);
            else {
                var iconButton = panel.querySelector('[data-customize-icon="' + element.dataset.iconKey + '"]');
                if (iconButton) toggleIcon(iconButton);
            }
            return;
        }
        if (event.key === 'Enter' || event.key === ' ') {
            event.preventDefault();
            var record = recordFor(element);
            var destination = window.prompt('Move to grid cell (x, y):', record.x + ', ' + record.y);
            if (destination === null) return;
            var coordinates = destination.match(/^\s*(-?\d+)\s*,\s*(-?\d+)\s*$/);
            if (!coordinates || !moveItem(element, Number(coordinates[1]), Number(coordinates[2]))) {
                element.classList.add('desktop-drop-rejected');
            }
            return;
        }

        if (event.shiftKey) return;
        var offsets = {
            ArrowLeft: [-1, 0],
            ArrowRight: [1, 0],
            ArrowUp: [0, -1],
            ArrowDown: [0, 1],
        };
        var offset = offsets[event.key];
        if (!offset) return;
        event.preventDefault();
        var record = recordFor(element);
        moveItem(element, record.x + offset[0], record.y + offset[1]);
    });

    window.addEventListener('resize', function () {
        if (editing) setGridMetrics();
    });
})();
