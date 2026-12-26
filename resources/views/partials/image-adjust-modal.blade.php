<div class="settings-modal hidden" id="imageAdjustModal"
     data-image-adjust-modal
     data-profile-update-url="{{ route('profile.update') }}"
     data-wallpaper-upload-url="{{ route('profile.wallpaper.upload') }}"
     data-csrf-token="{{ csrf_token() }}">
    <div class="settings-modal-content" style="max-width: 420px; height: auto; max-height: 80vh;">
        <div class="settings-modal-header">
            <h2 id="imageAdjustTitle">Adjust Image</h2>
            <button type="button" class="settings-modal-close" onclick="closeImageAdjustModal()">✕</button>
        </div>
        <div style="padding: 1rem;">
            <div id="imageAdjustViewport" style="background: var(--surface-sunken); overflow: hidden; margin: 0 auto; position: relative;">
                <img id="imageAdjustPreview" src="" alt="Preview" style="display: block; max-width: none;">
            </div>

            <div id="imageAdjustControls" style="margin-top: 0.75rem;">
                <label for="imageAdjustZoom" style="font-size: 0.65rem; color: var(--text-muted); display: block; margin-bottom: 0.2rem;">Zoom</label>
                <input type="range" id="imageAdjustZoom" min="100" max="300" value="100" style="width: 100%;">
                <p class="settings-hint" style="margin-top: 0.3rem;">Drag the image to reposition it.</p>
            </div>

            <p id="imageAdjustGifNotice" class="settings-hint hidden" style="margin-top: 0.75rem;">
                Animated GIFs upload as-is — cropping isn't available yet for animated images, since it would flatten them to a single frame.
            </p>
        </div>
        <div style="padding: 0.6rem 1rem; border-top: 1px solid var(--border-default); display: flex; justify-content: flex-end; gap: 0.5rem;">
            <button type="button" class="settings-btn" onclick="closeImageAdjustModal()">Cancel</button>
            <button type="button" class="settings-btn" id="imageAdjustSaveBtn" onclick="saveImageAdjust()">Save</button>
        </div>
    </div>
</div>

@push('scripts')
<script src="{{ asset('js/image-adjust.js') }}"></script>
@endpush
