(function () {
    'use strict';

    var root = document.querySelector('[data-desktop-root][data-desktop-can-customize="true"]');
    if (!root) return;

    var grid = root.querySelector('.desktop-grid');
    var panel = root.querySelector('[data-desktop-customize-panel]');
    var wallpaperLayer = root.querySelector('[data-desktop-wallpaper]');
    var wallpaperMode = panel && panel.querySelector('[data-wallpaper-mode]');
    var ghost = root.querySelector('[data-desktop-drag-ghost]');
    var status = root.querySelector('[data-desktop-customize-status]');
    var columns = Number(root.dataset.desktopColumns);
    var rows = Number(root.dataset.desktopRows);
    var rowHeight = Number(root.dataset.desktopRowHeight);
    var iconWidth = Number(root.dataset.desktopIconWidth);
    var iconHeight = Number(root.dataset.desktopIconHeight);
    var inFlight = false;
    var editing = false;
    var drag = null;
    var disabledBeforeRequest = [];
    var layout;
    var wallpaper = {
        type: wallpaperLayer && wallpaperLayer.dataset.wallpaperType !== 'default'
            ? wallpaperLayer.dataset.wallpaperType
            : null,
        value: wallpaperLayer && wallpaperLayer.dataset.wallpaperValue || null,
        mode: wallpaperLayer && wallpaperLayer.dataset.wallpaperMode || null,
    };
    var savedWallpaper = Object.assign({}, wallpaper);
    var wallpaperAvailable = root.dataset.desktopWallpaperAvailable === 'true';
    var savedWallpaperAvailable = wallpaperAvailable;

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

    function widgetForType(type) {
        return layout.widgets.filter(function (item) { return item.type === type; })[0] || null;
    }

    function elementForWidget(record) {
        return Array.prototype.find.call(root.querySelectorAll('[data-desktop-widget]'), function (element) {
            return element.dataset.widgetId === record.id;
        }) || null;
    }

    function widgetSizes(element) {
        return JSON.parse(element.dataset.widgetSizes);
    }

    function wallpaperUrl(path) {
        if (typeof path !== 'string'
            || !/^wallpapers\/\d+\/[A-Za-z0-9_-]+\.(?:jpe?g|png|webp|gif)$/.test(path)) return null;
        var base = (root.dataset.desktopStorageBase || '/storage').replace(/\/+$/, '');
        return base + '/' + path.split('/').map(encodeURIComponent).join('/');
    }

    function updateWallpaperControls() {
        if (!wallpaperLayer) return;
        wallpaperLayer.dataset.wallpaperType = wallpaper.type || 'default';
        wallpaperLayer.dataset.wallpaperValue = wallpaper.value || '';
        wallpaperLayer.dataset.wallpaperMode = wallpaper.mode || 'fill';

        if (wallpaper.type === 'upload') {
            var imageUrl = wallpaperUrl(wallpaper.value);
            if (imageUrl) wallpaperLayer.style.setProperty('background-image', 'url(' + JSON.stringify(imageUrl) + ')');
            else wallpaperLayer.style.removeProperty('background-image');
        } else {
            wallpaperLayer.style.removeProperty('background-image');
        }

        panel.querySelectorAll('[data-wallpaper-choice]').forEach(function (button) {
            button.setAttribute('aria-pressed', String(
                wallpaper.type === button.dataset.wallpaperType
                && wallpaper.value === button.dataset.wallpaperValue
            ));
        });

        if (wallpaperMode) {
            var canChooseMode = wallpaper.type === 'preset' || wallpaper.type === 'upload';
            wallpaperMode.disabled = !canChooseMode;
            wallpaperMode.value = canChooseMode ? wallpaper.mode || 'fill' : 'fill';
        }

        var preview = panel.querySelector('[data-wallpaper-upload-preview]');
        var thumbnail = panel.querySelector('[data-wallpaper-upload-thumbnail]');
        var label = panel.querySelector('[data-wallpaper-upload-label]');
        var uploadUrl = wallpaper.type === 'upload' && wallpaperAvailable
            ? wallpaperUrl(wallpaper.value)
            : null;
        if (preview && thumbnail && label) {
            preview.hidden = !uploadUrl;
            if (uploadUrl) {
                thumbnail.src = uploadUrl;
                label.textContent = wallpaper.value.split('/').pop();
            } else {
                thumbnail.removeAttribute('src');
                label.textContent = '';
            }
        }

        var savedUpload = panel.querySelector('[data-wallpaper-use-saved]');
        if (savedUpload) {
            savedUpload.hidden = savedWallpaper.type !== 'upload'
                || !savedWallpaperAvailable
                || !wallpaperUrl(savedWallpaper.value);
            savedUpload.setAttribute('aria-pressed', String(
                wallpaper.type === 'upload' && wallpaper.value === savedWallpaper.value
            ));
        }
    }

    function selectWallpaper(type, value, mode, available) {
        var canChooseMode = type === 'preset' || type === 'upload';
        wallpaper = {
            type: type,
            value: value,
            mode: canChooseMode ? (mode || 'fill') : 'fill',
        };
        wallpaperAvailable = !!available;
        updateWallpaperControls();
    }

    function showWidgetHint(type, message, isError) {
        var hint = panel.querySelector('[data-widget-hint-for="' + type + '"]');
        if (!hint) return;
        hint.textContent = message;
        hint.classList.toggle('hidden', !message);
        hint.classList.toggle('is-error', !!isError);
        if (message) {
            window.setTimeout(function () {
                if (hint.textContent === message) {
                    hint.textContent = '';
                    hint.classList.add('hidden');
                    hint.classList.remove('is-error');
                }
            }, 2500);
        }
    }

    function applyWidgetSize(element, record, width, height) {
        record.w = width;
        record.h = height;
        element.dataset.desktopW = String(width);
        element.dataset.desktopH = String(height);
        element.style.setProperty('--desktop-w', width);
        element.style.setProperty('--desktop-h', height);
        updatePanel();
    }

    function updatePanel() {
        Array.prototype.forEach.call(panel.querySelectorAll('[data-customize-widget]'), function (button) {
            var exists = layout.widgets.some(function (item) {
                return item.type === button.dataset.customizeWidget;
            });
            button.setAttribute('aria-pressed', String(exists));
            button.querySelector('[data-widget-action-label]').textContent = exists ? 'Remove' : 'Add';
        });
        Array.prototype.forEach.call(panel.querySelectorAll('[data-widget-options-for]'), function (options) {
            var widget = widgetForType(options.dataset.widgetOptionsFor);
            options.hidden = !widget;
            options.querySelectorAll('[data-customize-widget-view]').forEach(function (button) {
                var selected = widget && widget.view === button.dataset.viewName;
                button.setAttribute('aria-pressed', String(!!selected));
            });
            options.querySelectorAll('[data-widget-size-options]').forEach(function (sizes) {
                var visible = widget && widget.view === sizes.dataset.widgetSizeView;
                sizes.hidden = !visible;
                sizes.querySelectorAll('[data-customize-size]').forEach(function (button) {
                    button.setAttribute('aria-pressed', String(!!visible
                        && widget.w === Number(button.dataset.sizeWidth)
                        && widget.h === Number(button.dataset.sizeHeight)));
                });
            });
        });
        Array.prototype.forEach.call(panel.querySelectorAll('[data-customize-icon]'), function (button) {
            var key = button.dataset.customizeIcon;
            var visible = layout.icons.some(function (item) { return item.key === key; });
            button.setAttribute('aria-pressed', String(visible));
            button.querySelector('[data-icon-action-label]').textContent = visible ? 'Hide' : 'Show';
        });
        updateWallpaperControls();
    }

    function setGridMetrics() {
        var width = grid.getBoundingClientRect().width / columns;
        grid.style.setProperty('--desktop-cell-width', width + 'px');
        grid.style.setProperty('--desktop-cell-height', rowHeight + 'px');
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
        disabledBeforeRequest.forEach(function (control) {
            control.element.disabled = control.disabled;
        });
        disabledBeforeRequest = [];
    }

    function sendLayout(value, wallpaperValue) {
        if (inFlight) return;

        var csrf = document.querySelector('meta[name="csrf-token"]');
        if (!csrf || !csrf.content) {
            setStatus('Unable to save: the CSRF token is missing.', true);
            return;
        }

        inFlight = true;
        disabledBeforeRequest = Array.prototype.map.call(panel.querySelectorAll('button, select, input'), function (element) {
            var control = { element: element, disabled: element.disabled };
            element.disabled = true;
            return control;
        });
        setStatus('Saving desktop…', false);

        fetch(root.dataset.desktopSaveUrl, {
            method: 'PATCH',
            headers: {
                'Accept': 'application/json',
                'Content-Type': 'application/json',
                'X-CSRF-TOKEN': csrf.content,
            },
            body: JSON.stringify({ layout: value, wallpaper: wallpaperValue }),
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
        widget.dataset.widgetSizes = button.dataset.widgetSizes;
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

        var resize = document.createElement('button');
        resize.type = 'button';
        resize.className = 'desktop-widget-resize';
        resize.dataset.widgetResize = '';
        resize.setAttribute('aria-label', 'Resize ' + button.dataset.widgetTitle + ' widget');
        resize.appendChild(document.createElement('span'));

        var body = document.createElement('div');
        body.className = 'desktop-widget-body';
        var empty = document.createElement('p');
        empty.className = 'desktop-widget-empty';
        empty.textContent = 'Save to load this widget.';
        body.appendChild(empty);

        widget.appendChild(header);
        widget.appendChild(resize);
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

    function changeWidgetView(button) {
        if (button.disabled) return;
        var type = button.dataset.customizeWidgetView;
        var record = widgetForType(type);
        var element = record && elementForWidget(record);
        if (!record || !element) return;

        var sizes = JSON.parse(button.dataset.viewSizes);
        var width = record.w;
        var height = record.h;
        var validSize = Object.keys(sizes).some(function (name) {
            return sizes[name].w === width && sizes[name].h === height;
        });
        var adjusted = !validSize;
        if (adjusted) {
            var defaultSize = sizes[button.dataset.viewDefaultSize];
            width = defaultSize.w;
            height = defaultSize.h;
        }
        if (!canPlace(record.x, record.y, width, height, record)) {
            showWidgetHint(type, 'That view size would overlap or exceed the desktop.', true);
            return;
        }

        record.view = button.dataset.viewName;
        element.dataset.widgetView = record.view;
        element.dataset.widgetSizes = JSON.stringify(sizes);
        applyWidgetSize(element, record, width, height);
        showWidgetHint(type, adjusted ? 'Size adjusted to fit view.' : '', false);
    }

    function changeWidgetSize(button) {
        var type = button.dataset.customizeSize;
        var record = widgetForType(type);
        var element = record && elementForWidget(record);
        if (!record || !element || record.view !== button.dataset.sizeView || button.disabled) return;

        var width = Number(button.dataset.sizeWidth);
        var height = Number(button.dataset.sizeHeight);
        if (!canPlace(record.x, record.y, width, height, record)) {
            showWidgetHint(type, 'That size would overlap or exceed the desktop.', true);
            return;
        }
        applyWidgetSize(element, record, width, height);
        showWidgetHint(type, '', false);
    }

    function nearestSize(sizes, width, height) {
        var nearest = null;
        var distance = Infinity;
        Object.keys(sizes).forEach(function (name) {
            var candidate = sizes[name];
            var nextDistance = Math.abs(candidate.w - width) + Math.abs(candidate.h - height);
            if (nextDistance < distance) {
                nearest = { name: name, w: candidate.w, h: candidate.h };
                distance = nextDistance;
            }
        });
        return nearest;
    }

    function nearestDirectionalSize(sizes, current, direction) {
        var targetWidth = current.w + (direction === 'ArrowRight' ? 1 : direction === 'ArrowLeft' ? -1 : 0);
        var targetHeight = current.h + (direction === 'ArrowDown' ? 1 : direction === 'ArrowUp' ? -1 : 0);
        var nearest = null;
        var distance = Infinity;

        Object.keys(sizes).forEach(function (name) {
            var candidate = sizes[name];
            var movesInDirection = direction === 'ArrowRight' ? candidate.w > current.w
                : direction === 'ArrowLeft' ? candidate.w < current.w
                    : direction === 'ArrowDown' ? candidate.h > current.h
                        : candidate.h < current.h;
            if (!movesInDirection) return;

            var nextDistance = Math.abs(candidate.w - targetWidth) + Math.abs(candidate.h - targetHeight);
            if (nextDistance < distance) {
                nearest = candidate;
                distance = nextDistance;
            }
        });
        return nearest;
    }

    function resizeWidgetTo(element, width, height) {
        var record = recordFor(element);
        if (!record || !element.hasAttribute('data-desktop-widget')) return false;
        var sizes = widgetSizes(element);
        var isRegisteredSize = Object.keys(sizes).some(function (name) {
            return sizes[name].w === width && sizes[name].h === height;
        });
        if (!isRegisteredSize) return false;
        if (!canPlace(record.x, record.y, width, height, record)) {
            showWidgetHint(record.type, 'That size would overlap or exceed the desktop.', true);
            return false;
        }
        applyWidgetSize(element, record, width, height);
        showWidgetHint(record.type, '', false);
        return true;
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
        if (event.target.closest('[data-widget-remove]')) return;
        var resizeHandle = event.target.closest('[data-widget-resize]');
        var element = resizeHandle
            ? resizeHandle.closest('[data-desktop-widget]')
            : event.target.closest('[data-desktop-item]');
        if (!element) return;
        var record = recordFor(element);
        if (!record) return;
        event.preventDefault();
        element.focus();
        drag = {
            element: element,
            record: record,
            mode: resizeHandle ? 'resize' : 'move',
            pointerId: event.pointerId,
            startX: event.clientX,
            startY: event.clientY,
            x: record.x,
            y: record.y,
            size: null,
            moved: false,
        };
        if (element.setPointerCapture) element.setPointerCapture(event.pointerId);
    });

    window.addEventListener('pointermove', function (event) {
        if (!drag || event.pointerId !== drag.pointerId) return;
        if (!drag.moved && Math.hypot(event.clientX - drag.startX, event.clientY - drag.startY) < 3) return;
        drag.moved = true;
        var rect = grid.getBoundingClientRect();
        var cellWidth = rect.width / columns;
        if (drag.mode === 'resize') {
            var width = Math.max(1, Math.floor((event.clientX - rect.left) / cellWidth) - drag.record.x + 1);
            var height = Math.max(1, Math.floor((event.clientY - rect.top) / rowHeight) - drag.record.y + 1);
            drag.size = nearestSize(widgetSizes(drag.element), width, height);
            if (drag.size) {
                showGhost(drag.record.x, drag.record.y, drag.size.w, drag.size.h);
            } else {
                ghost.classList.add('hidden');
            }
        } else {
            drag.x = Math.floor((event.clientX - rect.left) / cellWidth);
            drag.y = Math.floor((event.clientY - rect.top) / rowHeight);
            var dimensions = dimensionsFor(drag.element);
            showGhost(drag.x, drag.y, dimensions.width, dimensions.height);
        }
    });

    window.addEventListener('pointerup', function (event) {
        if (!drag || event.pointerId !== drag.pointerId) return;
        var rejected = false;
        if (drag.moved) {
            if (drag.mode === 'resize') {
                rejected = !drag.size || !resizeWidgetTo(drag.element, drag.size.w, drag.size.h);
            } else {
                rejected = !moveItem(drag.element, drag.x, drag.y);
            }
        }
        clearDrag(rejected);
    });

    window.addEventListener('pointercancel', function () {
        clearDrag(false);
    });

    root.addEventListener('click', function (event) {
        if (!editing || inFlight) return;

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
        var wallpaperChoice = event.target.closest('[data-wallpaper-choice]');
        if (wallpaperChoice) {
            var nextMode = wallpaper.type === 'preset' || wallpaper.type === 'upload'
                ? wallpaper.mode
                : 'fill';
            selectWallpaper(wallpaperChoice.dataset.wallpaperType, wallpaperChoice.dataset.wallpaperValue, nextMode, false);
            return;
        }
        if (event.target.closest('[data-wallpaper-use-saved]')) {
            selectWallpaper(savedWallpaper.type, savedWallpaper.value, savedWallpaper.mode, savedWallpaperAvailable);
            return;
        }
        if (event.target.closest('[data-wallpaper-upload-trigger]')) {
            var wallpaperInput = panel.querySelector('[data-wallpaper-file-input]');
            if (wallpaperInput) wallpaperInput.click();
            return;
        }
        var viewButton = event.target.closest('[data-customize-widget-view]');
        if (viewButton) {
            changeWidgetView(viewButton);
            return;
        }
        var sizeButton = event.target.closest('[data-customize-size]');
        if (sizeButton) {
            changeWidgetSize(sizeButton);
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
            sendLayout(layout, wallpaper);
            return;
        }
        if (event.target.closest('[data-desktop-cancel]') || event.target.closest('[data-desktop-customize-close]')) {
            cancelChanges();
            return;
        }
        if (event.target.closest('[data-desktop-reset]')) {
            if (window.confirm('Reset your desktop layout and wallpaper to their defaults? This saves immediately.')) {
                sendLayout(null, { type: null, value: null, mode: null });
            }
            return;
        }
        if (event.target.closest('[data-desktop-item]')) event.preventDefault();
    });

    root.addEventListener('change', function (event) {
        if (!editing || inFlight || !event.target.matches('[data-wallpaper-mode]')) return;
        selectWallpaper(wallpaper.type, wallpaper.value, event.target.value, wallpaperAvailable);
    });

    window.addEventListener('desktop:wallpaper-uploaded', function (event) {
        if (!editing || !event.detail || !event.detail.path) return;
        selectWallpaper('upload', event.detail.path, wallpaper.mode, true);
        setStatus('Wallpaper uploaded. Save to apply it to your desktop.', false);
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
        if (event.shiftKey) {
            if (!element.hasAttribute('data-desktop-widget')) return;
            var sizes = widgetSizes(element);
            var exactWidth = record.w + (event.key === 'ArrowRight' ? 1 : event.key === 'ArrowLeft' ? -1 : 0);
            var exactHeight = record.h + (event.key === 'ArrowDown' ? 1 : event.key === 'ArrowUp' ? -1 : 0);
            var exactSize = Object.keys(sizes).map(function (name) { return sizes[name]; }).filter(function (size) {
                return size.w === exactWidth && size.h === exactHeight;
            })[0];
            var nextSize = exactSize || nearestDirectionalSize(sizes, record, event.key);
            if (nextSize) resizeWidgetTo(element, nextSize.w, nextSize.h);
            return;
        }
        moveItem(element, record.x + offset[0], record.y + offset[1]);
    });

    window.addEventListener('resize', function () {
        if (editing) setGridMetrics();
    });
})();
