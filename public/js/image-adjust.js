(function () {
    'use strict';

    var IMAGE_ADJUST_SIZES = {
        avatar: { viewportW: 260, viewportH: 260, outputW: 512, outputH: 512, borderRadius: '50%' },
        banner: { viewportW: 380, viewportH: 100, outputW: 1200, outputH: 315, borderRadius: '0' },
        wallpaper: { viewportW: 380, viewportH: 214, outputW: 1600, outputH: 900, borderRadius: '0' },
    };

    var imgAdjustState = {
        fieldName: null,
        file: null,
        isGif: false,
        naturalWidth: 0,
        naturalHeight: 0,
        baseScale: 1,
        zoom: 1,
        offsetX: 0,
        offsetY: 0,
        dragging: false,
        dragStartX: 0,
        dragStartY: 0,
        dragOffsetStartX: 0,
        dragOffsetStartY: 0,
    };

    function sizesFor(fieldName) {
        return IMAGE_ADJUST_SIZES[fieldName];
    }

    function openImageAdjustModal(inputEl, fieldName) {
        var file = inputEl.files && inputEl.files[0];
        if (!file) return;
        var sizes = sizesFor(fieldName);
        if (!sizes) return;

        var viewport = document.getElementById('imageAdjustViewport');
        var preview = document.getElementById('imageAdjustPreview');
        var controls = document.getElementById('imageAdjustControls');
        var gifNotice = document.getElementById('imageAdjustGifNotice');
        var zoomSlider = document.getElementById('imageAdjustZoom');

        imgAdjustState.fieldName = fieldName;
        imgAdjustState.file = file;
        imgAdjustState.isGif = file.type === 'image/gif';
        imgAdjustState.zoom = 1;
        zoomSlider.value = 100;

        var label = fieldName === 'avatar' ? 'Avatar' : fieldName === 'banner' ? 'Banner' : 'Wallpaper';
        document.getElementById('imageAdjustTitle').textContent = 'Adjust ' + label;

        viewport.style.width = sizes.viewportW + 'px';
        viewport.style.height = sizes.viewportH + 'px';
        viewport.style.borderRadius = sizes.borderRadius;
        controls.classList.toggle('hidden', imgAdjustState.isGif);
        gifNotice.classList.toggle('hidden', !imgAdjustState.isGif);

        var reader = new FileReader();
        reader.onload = function (event) {
            preview.src = event.target.result;
            preview.onload = function () {
                imgAdjustState.naturalWidth = preview.naturalWidth;
                imgAdjustState.naturalHeight = preview.naturalHeight;
                imgAdjustState.baseScale = Math.max(
                    sizes.viewportW / preview.naturalWidth,
                    sizes.viewportH / preview.naturalHeight
                );
                imgAdjustState.offsetX = 0;
                imgAdjustState.offsetY = 0;
                centerImage(sizes);
                renderImageTransform(sizes);
            };
        };
        reader.readAsDataURL(file);
        document.getElementById('imageAdjustModal').classList.remove('hidden');
    }

    function centerImage(sizes) {
        var scale = imgAdjustState.baseScale * imgAdjustState.zoom;
        var displayedW = imgAdjustState.naturalWidth * scale;
        var displayedH = imgAdjustState.naturalHeight * scale;
        imgAdjustState.offsetX = (sizes.viewportW - displayedW) / 2;
        imgAdjustState.offsetY = (sizes.viewportH - displayedH) / 2;
    }

    function clampOffset(sizes) {
        var scale = imgAdjustState.baseScale * imgAdjustState.zoom;
        var displayedW = imgAdjustState.naturalWidth * scale;
        var displayedH = imgAdjustState.naturalHeight * scale;
        var minX = sizes.viewportW - displayedW;
        var minY = sizes.viewportH - displayedH;
        imgAdjustState.offsetX = Math.min(0, Math.max(minX, imgAdjustState.offsetX));
        imgAdjustState.offsetY = Math.min(0, Math.max(minY, imgAdjustState.offsetY));
    }

    function renderImageTransform(sizes) {
        var preview = document.getElementById('imageAdjustPreview');
        var scale = imgAdjustState.baseScale * imgAdjustState.zoom;
        preview.style.width = (imgAdjustState.naturalWidth * scale) + 'px';
        preview.style.height = (imgAdjustState.naturalHeight * scale) + 'px';
        preview.style.position = 'absolute';
        preview.style.left = imgAdjustState.offsetX + 'px';
        preview.style.top = imgAdjustState.offsetY + 'px';
    }

    function closeImageAdjustModal() {
        document.getElementById('imageAdjustModal').classList.add('hidden');
        var inputId = imgAdjustState.fieldName === 'wallpaper' ? 'wallpaperInput' : imgAdjustState.fieldName + 'Input';
        var input = document.getElementById(inputId);
        if (input) input.value = '';
        imgAdjustState = Object.assign({}, imgAdjustState, { file: null, dragging: false });
    }

    function startDrag(clientX, clientY) {
        if (!imgAdjustState.file) return;
        imgAdjustState.dragging = true;
        imgAdjustState.dragStartX = clientX;
        imgAdjustState.dragStartY = clientY;
        imgAdjustState.dragOffsetStartX = imgAdjustState.offsetX;
        imgAdjustState.dragOffsetStartY = imgAdjustState.offsetY;
    }

    function moveDrag(clientX, clientY) {
        if (!imgAdjustState.dragging) return;
        var sizes = sizesFor(imgAdjustState.fieldName);
        imgAdjustState.offsetX = imgAdjustState.dragOffsetStartX + (clientX - imgAdjustState.dragStartX);
        imgAdjustState.offsetY = imgAdjustState.dragOffsetStartY + (clientY - imgAdjustState.dragStartY);
        clampOffset(sizes);
        renderImageTransform(sizes);
    }

    function endDrag() {
        imgAdjustState.dragging = false;
    }

    function csrfToken() {
        var meta = document.querySelector('meta[name="csrf-token"]');
        var modal = document.getElementById('imageAdjustModal');
        return (meta && meta.content) || modal.dataset.csrfToken;
    }

    function uploadError(data) {
        if (data.errors) {
            var messages = Object.keys(data.errors).reduce(function (all, key) {
                return all.concat(data.errors[key]);
            }, []);
            if (messages.length) return messages[0];
        }
        return data.message || 'Something went wrong saving your image. Please try again.';
    }

    function saveImageAdjust() {
        if (!imgAdjustState.file) return;
        var sizes = sizesFor(imgAdjustState.fieldName);
        var saveBtn = document.getElementById('imageAdjustSaveBtn');
        saveBtn.disabled = true;
        saveBtn.textContent = 'Saving...';

        function finishUpload(blob) {
            if (!blob) {
                window.Toast.show('The image could not be prepared for upload.', 'error');
                saveBtn.disabled = false;
                saveBtn.textContent = 'Save';
                return;
            }

            var fieldName = imgAdjustState.fieldName;
            var modal = document.getElementById('imageAdjustModal');
            var formData = new FormData();
            formData.append(fieldName, blob, imgAdjustState.file.name);
            var headers = { 'Accept': 'application/json' };
            var url = modal.dataset.profileUpdateUrl;
            if (fieldName === 'wallpaper') {
                url = modal.dataset.wallpaperUploadUrl;
                headers['X-CSRF-TOKEN'] = csrfToken();
            } else {
                formData.append('_method', 'PATCH');
                formData.append('_token', csrfToken());
            }

            fetch(url, { method: 'POST', headers: headers, body: formData })
                .then(function (response) {
                    return response.json().then(function (data) {
                        if (!response.ok) throw new Error(uploadError(data));
                        return data;
                    });
                })
                .then(function (data) {
                    if (fieldName === 'avatar' && data.avatar_url) {
                        var avatar = document.getElementById('profileAvatarImg');
                        if (!avatar) {
                            var initial = document.getElementById('profileAvatarInitial');
                            avatar = document.createElement('img');
                            avatar.id = 'profileAvatarImg';
                            avatar.alt = 'Avatar';
                            avatar.style.cssText = 'width:100%;height:100%;object-fit:cover;';
                            initial.replaceWith(avatar);
                        }
                        avatar.src = data.avatar_url;
                    } else if (fieldName === 'banner' && data.banner_url) {
                        var banner = document.getElementById('bannerImage');
                        var container = document.getElementById('bannerContainer');
                        if (!banner) {
                            banner = document.createElement('img');
                            banner.id = 'bannerImage';
                            banner.alt = 'Banner';
                            banner.draggable = false;
                            banner.style.cssText = 'width:100%;height:100%;object-fit:cover;object-position:center center;position:absolute;top:0;left:0;';
                            container.appendChild(banner);
                        }
                        banner.src = data.banner_url;
                    } else if (fieldName === 'wallpaper' && data.path) {
                        window.dispatchEvent(new CustomEvent('desktop:wallpaper-uploaded', {
                            detail: { path: data.path },
                        }));
                    }
                    closeImageAdjustModal();
                })
                .catch(function (error) {
                    window.Toast.show(error.message || 'Something went wrong saving your image. Please try again.', 'error');
                })
                .finally(function () {
                    saveBtn.disabled = false;
                    saveBtn.textContent = 'Save';
                });
        }

        if (imgAdjustState.isGif) {
            finishUpload(imgAdjustState.file);
            return;
        }

        var preview = document.getElementById('imageAdjustPreview');
        var scale = imgAdjustState.baseScale * imgAdjustState.zoom;
        var sourceX = -imgAdjustState.offsetX / scale;
        var sourceY = -imgAdjustState.offsetY / scale;
        var sourceW = sizes.viewportW / scale;
        var sourceH = sizes.viewportH / scale;
        var canvas = document.createElement('canvas');
        canvas.width = sizes.outputW;
        canvas.height = sizes.outputH;
        var context = canvas.getContext('2d');
        context.drawImage(preview, sourceX, sourceY, sourceW, sourceH, 0, 0, sizes.outputW, sizes.outputH);
        canvas.toBlob(function (blob) {
            finishUpload(blob);
        }, imgAdjustState.file.type === 'image/png' ? 'image/png' : 'image/jpeg', 0.92);
    }

    document.addEventListener('input', function (event) {
        if (event.target.id !== 'imageAdjustZoom') return;
        var sizes = sizesFor(imgAdjustState.fieldName);
        imgAdjustState.zoom = event.target.value / 100;
        clampOffset(sizes);
        renderImageTransform(sizes);
    });

    document.addEventListener('DOMContentLoaded', function () {
        var viewport = document.getElementById('imageAdjustViewport');
        if (!viewport) return;
        viewport.addEventListener('mousedown', function (event) { startDrag(event.clientX, event.clientY); });
        document.addEventListener('mousemove', function (event) { moveDrag(event.clientX, event.clientY); });
        document.addEventListener('mouseup', endDrag);
        viewport.addEventListener('touchstart', function (event) {
            var touch = event.touches[0];
            startDrag(touch.clientX, touch.clientY);
        });
        document.addEventListener('touchmove', function (event) {
            if (!imgAdjustState.dragging) return;
            var touch = event.touches[0];
            moveDrag(touch.clientX, touch.clientY);
        });
        document.addEventListener('touchend', endDrag);
    });

    window.openImageAdjustModal = openImageAdjustModal;
    window.closeImageAdjustModal = closeImageAdjustModal;
    window.saveImageAdjust = saveImageAdjust;
})();
