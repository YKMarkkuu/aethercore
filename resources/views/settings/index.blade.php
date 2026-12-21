@extends('layouts.app')

@section('title', 'Settings')
@section('content')
    <div class="xp-panel" style="height: 100%; min-height: 420px; overflow: hidden; display: flex; margin-bottom: 0;">
        @include('partials.settings-content')
    </div>
@endsection
