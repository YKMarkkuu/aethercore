<footer class="taskbar" id="taskbar" aria-label="Taskbar">
    <button type="button" class="start-btn" id="startButton"
            data-popup-toggle="startMenu" aria-haspopup="true" aria-expanded="false" aria-controls="startMenu">
        @include('partials.icon', ['type' => 'start', 'size' => 16])
        <span>Start</span>
    </button>

    <div class="taskbar-windows" id="taskWindows" role="group" aria-label="Open windows">
    </div>
    <template id="taskCloseIcon">@include('partials.icon', ['type' => 'close', 'size' => 10])</template>

    @include('partials.tray')
</footer>
